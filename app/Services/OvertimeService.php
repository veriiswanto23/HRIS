<?php

namespace App\Services;

use App\Enums\UserRole;
use App\Models\AppNotification;
use App\Models\ApprovalLog;
use App\Models\AttendanceRecord;
use App\Models\Employee;
use App\Models\Holiday;
use App\Models\OvertimePeriodLock;
use App\Models\OvertimeRequest;
use App\Models\Roster;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class OvertimeService
{
    public const TIMEZONE = 'Asia/Jakarta';

    public const MAX_DAILY_MINUTES = 240; // 4 jam/hari (Keputusan A6 / PP 35/2021)

    public const MAX_WEEKLY_MINUTES = 1080; // 18 jam/minggu (Keputusan A6 / PP 35/2021)

    /**
     * Menentukan kategori lembur dari master hari libur nasional & roster mingguan (bukan hardcode).
     */
    public function resolveCategory(Employee $employee, string $workDate): string
    {
        $isNationalHoliday = Holiday::where('date', $workDate)
            ->where('type', 'libur_nasional')
            ->exists();

        if ($isNationalHoliday) {
            return 'hari_libur_nasional';
        }

        $roster = Roster::where('employee_id', $employee->id)
            ->where('work_date', $workDate)
            ->first();

        if ($roster) {
            return $roster->is_day_off ? 'hari_libur_mingguan' : 'hari_kerja';
        }

        $dayIso = Carbon::parse($workDate, self::TIMEZONE)->dayOfWeekIso;

        return in_array($dayIso, [6, 7], true) ? 'hari_libur_mingguan' : 'hari_kerja';
    }

    /**
     * Memvalidasi aturan lembur sesuai keputusan A6:
     * - Pengajuan wajib SEBELUM lembur
     * - Maksimal 4 jam/hari & 18 jam/minggu
     * - Periode belum terkunci
     *
     * @throws ValidationException
     */
    public function validateSubmission(
        Employee $employee,
        string $workDate,
        Carbon $plannedStart,
        Carbon $plannedEnd,
        bool $isSubmitting = true,
    ): int {
        $periodMonth = Carbon::parse($workDate, self::TIMEZONE)->format('Y-m');
        if (OvertimePeriodLock::where('period_month', $periodMonth)->exists()) {
            throw ValidationException::withMessages([
                'work_date' => "Periode lembur {$periodMonth} sudah ditutup/terkunci.",
            ]);
        }

        if ($plannedEnd->lte($plannedStart)) {
            throw ValidationException::withMessages([
                'planned_end' => 'Jam selesai lembur harus lebih besar dari jam mulai.',
            ]);
        }

        // Keputusan A6: wajib diajukan SEBELUM waktu lembur dimulai
        if ($isSubmitting && $plannedStart->lte(now(self::TIMEZONE))) {
            throw ValidationException::withMessages([
                'planned_start' => 'Pengajuan lembur wajib dilakukan sebelum waktu lembur dimulai.',
            ]);
        }

        $plannedMinutes = (int) $plannedStart->diffInMinutes($plannedEnd);

        // Batas 4 jam/hari
        $existingDailyMinutes = (int) OvertimeRequest::where('employee_id', $employee->id)
            ->where('work_date', $workDate)
            ->whereIn('status', ['diajukan', 'menunggu_hr', 'disetujui'])
            ->sum('planned_minutes');

        if (($existingDailyMinutes + $plannedMinutes) > self::MAX_DAILY_MINUTES) {
            throw ValidationException::withMessages([
                'planned_end' => sprintf(
                    'Melewati batas lembur harian maksimal 4 jam (240 menit). Sudah tercatat %d menit, ditambah %d menit.',
                    $existingDailyMinutes,
                    $plannedMinutes,
                ),
            ]);
        }

        // Batas 18 jam/minggu (Senin–Minggu)
        $weekStart = Carbon::parse($workDate, self::TIMEZONE)->startOfWeek(Carbon::MONDAY)->toDateString();
        $weekEnd = Carbon::parse($workDate, self::TIMEZONE)->endOfWeek(Carbon::SUNDAY)->toDateString();

        $existingWeeklyMinutes = (int) OvertimeRequest::where('employee_id', $employee->id)
            ->whereBetween('work_date', [$weekStart, $weekEnd])
            ->whereIn('status', ['diajukan', 'menunggu_hr', 'disetujui'])
            ->sum('planned_minutes');

        if (($existingWeeklyMinutes + $plannedMinutes) > self::MAX_WEEKLY_MINUTES) {
            throw ValidationException::withMessages([
                'planned_end' => sprintf(
                    'Melewati batas lembur mingguan maksimal 18 jam (1080 menit). Sudah tercatat %d menit, ditambah %d menit.',
                    $existingWeeklyMinutes,
                    $plannedMinutes,
                ),
            ]);
        }

        return $plannedMinutes;
    }

    /**
     * Menghitung jam lembur aktual dari absensi Tahap 2 bila tersedia (selisih vs pengajuan).
     */
    public function computeActualMinutes(OvertimeRequest $req): ?int
    {
        $clockIn = AttendanceRecord::where('employee_id', $req->employee_id)
            ->where('work_date', $req->work_date->format('Y-m-d'))
            ->where('type', 'clock_in')
            ->where('review_status', '!=', 'ditolak')
            ->first();

        $clockOut = AttendanceRecord::where('employee_id', $req->employee_id)
            ->where('work_date', $req->work_date->format('Y-m-d'))
            ->where('type', 'clock_out')
            ->where('review_status', '!=', 'ditolak')
            ->first();

        if (! $clockIn || ! $clockOut) {
            return null;
        }

        // Irisan waktu aktual hadir dengan rentang rencana lembur
        $effectiveStart = $clockIn->client_recorded_at->gt($req->planned_start)
            ? $clockIn->client_recorded_at
            : $req->planned_start;
        $effectiveEnd = $clockOut->client_recorded_at->lt($req->planned_end)
            ? $clockOut->client_recorded_at
            : $req->planned_end;

        if ($effectiveEnd->lte($effectiveStart)) {
            return 0;
        }

        return (int) $effectiveStart->diffInMinutes($effectiveEnd);
    }

    /**
     * Approval berjenjang lembur (Supervisor -> HR) dengan penyimpanan jam sah terkunci.
     */
    public function processDecision(
        OvertimeRequest $req,
        User $approver,
        string $decision,
        ?int $approvedMinutes = null,
        ?string $notes = null,
    ): OvertimeRequest {
        return DB::transaction(function () use ($req, $approver, $decision, $approvedMinutes, $notes) {
            $locked = OvertimeRequest::with('employee')->whereKey($req->id)->lockForUpdate()->firstOrFail();

            if ($locked->is_locked || OvertimePeriodLock::where('period_month', $locked->period_month)->exists()) {
                throw ValidationException::withMessages([
                    'decision' => "Lembur periode {$locked->period_month} sudah terkunci dan tidak dapat diubah.",
                ]);
            }

            $actual = $this->computeActualMinutes($locked);
            $stepName = $locked->current_step === 'supervisor' ? 'supervisor' : 'hr';

            ApprovalLog::create([
                'approvable_type' => 'OvertimeRequest',
                'approvable_id' => $locked->id,
                'step' => $stepName,
                'decision' => $decision,
                'approver_id' => $approver->id,
                'notes' => $notes,
                'created_at' => now(),
            ]);

            if ($decision === 'ditolak') {
                $locked->update([
                    'status' => 'ditolak',
                    'current_step' => 'selesai',
                    'actual_minutes' => $actual,
                    'approved_minutes' => 0,
                    'finalized_at' => now(),
                ]);
                return $locked;
            }

            if ($locked->current_step === 'supervisor') {
                $locked->update([
                    'status' => 'menunggu_hr',
                    'current_step' => 'hr',
                    'actual_minutes' => $actual,
                ]);
                return $locked;
            }

            // Final approval HR -> jam sah menggunakan input HR atau min(planned, actual bila ada)
            $verifiedMinutes = $approvedMinutes !== null
                ? min($approvedMinutes, self::MAX_DAILY_MINUTES)
                : ($actual !== null ? min((int) $locked->planned_minutes, $actual) : (int) $locked->planned_minutes);

            $locked->update([
                'status' => 'disetujui',
                'current_step' => 'selesai',
                'actual_minutes' => $actual,
                'approved_minutes' => max(0, $verifiedMinutes),
                'finalized_at' => now(),
            ]);

            $ownerUserId = User::where('employee_id', $locked->employee_id)->value('id');
            if ($ownerUserId) {
                AppNotification::create([
                    'user_id' => $ownerUserId,
                    'type' => 'overtime_decision',
                    'title' => 'Pengajuan Lembur Disetujui',
                    'message' => "Lembur tanggal {$locked->work_date->format('d/m/Y')} disetujui ({$verifiedMinutes} menit, kompensasi: {$locked->compensation_type}).",
                    'data' => ['overtime_request_id' => $locked->id],
                    'created_at' => now(),
                ]);
            }

            AuditLogger::log(
                action: 'overtime_approved',
                auditable: $locked,
                newValues: [
                    'category' => $locked->category,
                    'planned_minutes' => $locked->planned_minutes,
                    'actual_minutes' => $actual,
                    'approved_minutes' => $verifiedMinutes,
                    'compensation_type' => $locked->compensation_type,
                ],
                description: "Menyetujui lembur {$locked->employee->full_name} ({$verifiedMinutes} mnt, {$locked->category})",
                actor: $approver,
            );

            return $locked;
        });
    }

    public function hasSupervisorApprover(Employee $employee): bool
    {
        return User::whereIn('role', [UserRole::CONTROL_ROOM->value, UserRole::COMMAND_CENTER->value])
            ->where('is_active', true)
            ->get()
            ->contains(fn (User $u) => Employee::visibleTo($u)->whereKey($employee->id)->exists()
                && (int) $u->employee_id !== (int) $employee->id);
    }
}
