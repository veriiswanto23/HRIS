<?php

namespace App\Services;

use App\Enums\UserRole;
use App\Models\AppNotification;
use App\Models\ApprovalLog;
use App\Models\AttendanceDailySummary;
use App\Models\Employee;
use App\Models\Holiday;
use App\Models\LeaveBalance;
use App\Models\LeaveBalanceLog;
use App\Models\LeaveRequest;
use App\Models\LeaveType;
use App\Models\Roster;
use App\Models\User;
use Carbon\Carbon;
use Carbon\CarbonPeriod;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class LeaveService
{
    public const TIMEZONE = 'Asia/Jakarta';

    /**
     * Memastikan saldo cuti tahunan/tertentu karyawan untuk suatu tahun tersedia.
     * Sesuai keputusan A1 & A2:
     * - Cuti Tahunan 12 hari diberikan penuh SETELAH masa kerja 12 bulan (bukan prorata).
     * - Carry-over tanpa batas hari, hangus akhir Juni (30 Juni) tahun berikutnya.
     */
    public function ensureBalance(Employee $employee, LeaveType $leaveType, int $year, ?User $actor = null): LeaveBalance
    {
        $existing = LeaveBalance::where('employee_id', $employee->id)
            ->where('leave_type_id', $leaveType->id)
            ->where('year', $year)
            ->first();

        if ($existing) {
            return $existing;
        }

        // Cek masa kerja minimum pada akhir tahun berjalan (atau hari ini untuk tahun ini)
        $referenceDate = Carbon::create($year, 12, 31, 23, 59, 59, self::TIMEZONE);
        $today = now(self::TIMEZONE);
        $checkDate = $referenceDate->lt($today) ? $referenceDate : $today;
        $joinDate = Carbon::parse($employee->join_date, self::TIMEZONE);
        $tenureMonths = $joinDate->diffInMonths($checkDate, false);

        $entitlement = 0.0;
        if ($leaveType->deducts_balance && $tenureMonths >= (int) $leaveType->min_tenure_months) {
            $entitlement = (float) $leaveType->annual_quota;
        }

        // Carry-over dari tahun sebelumnya (jika ada & jenis cuti punya carry_over_expiry_month)
        $carryOver = 0.0;
        $expiresAt = null;
        if ($leaveType->deducts_balance && $leaveType->carry_over_expiry_month) {
            $prevBalance = LeaveBalance::where('employee_id', $employee->id)
                ->where('leave_type_id', $leaveType->id)
                ->where('year', $year - 1)
                ->first();

            if ($prevBalance) {
                $prevRemaining = $prevBalance->availableDays(sprintf('%04d-12-31', $year - 1));
                $carryOver = $leaveType->max_carry_over_days !== null
                    ? min($prevRemaining, (float) $leaveType->max_carry_over_days)
                    : $prevRemaining; // Keputusan A2: NULL = tanpa batas!

                if ($carryOver > 0) {
                    $expiresAt = Carbon::create($year, (int) $leaveType->carry_over_expiry_month, 1, 0, 0, 0, self::TIMEZONE)
                        ->endOfMonth()
                        ->toDateString(); // 30 Juni untuk bulan 6
                }
            }
        }

        return DB::transaction(function () use ($employee, $leaveType, $year, $entitlement, $carryOver, $expiresAt, $actor) {
            $balance = LeaveBalance::create([
                'employee_id' => $employee->id,
                'leave_type_id' => $leaveType->id,
                'year' => $year,
                'entitlement_days' => $entitlement,
                'carry_over_days' => $carryOver,
                'carried_expires_at' => $expiresAt,
                'used_days' => 0,
                'pending_days' => 0,
                'forfeited_days' => 0,
            ]);

            if ($entitlement > 0) {
                LeaveBalanceLog::create([
                    'leave_balance_id' => $balance->id,
                    'change_type' => 'alokasi',
                    'amount' => $entitlement,
                    'balance_after' => $entitlement,
                    'notes' => "Alokasi hak {$leaveType->name} tahun {$year}",
                    'created_by' => $actor?->id,
                    'created_at' => now(),
                ]);
            }

            if ($carryOver > 0) {
                LeaveBalanceLog::create([
                    'leave_balance_id' => $balance->id,
                    'change_type' => 'carry_over',
                    'amount' => $carryOver,
                    'balance_after' => $entitlement + $carryOver,
                    'notes' => "Carry-over dari tahun ".($year - 1)." (hangus {$expiresAt})",
                    'created_by' => $actor?->id,
                    'created_at' => now(),
                ]);
            }

            return $balance;
        });
    }

    /**
     * Menghitung jumlah hari kerja dalam rentang tanggal (mengecualikan libur nasional & hari off roster/akhir pekan).
     */
    public function countWorkingDays(Employee $employee, string $startDate, string $endDate): float
    {
        $start = Carbon::parse($startDate, self::TIMEZONE)->startOfDay();
        $end = Carbon::parse($endDate, self::TIMEZONE)->startOfDay();

        $holidays = Holiday::whereBetween('date', [$start->toDateString(), $end->toDateString()])
            ->where('type', 'libur_nasional')
            ->pluck('date')
            ->map(fn ($d) => Carbon::parse($d)->toDateString())
            ->all();

        $rosters = Roster::where('employee_id', $employee->id)
            ->whereBetween('work_date', [$start->toDateString(), $end->toDateString()])
            ->get()
            ->keyBy(fn (Roster $r) => $r->work_date->format('Y-m-d'));

        $days = 0;
        foreach (CarbonPeriod::create($start, $end) as $date) {
            $dStr = $date->toDateString();
            if (in_array($dStr, $holidays, true)) {
                continue;
            }
            $roster = $rosters->get($dStr);
            if ($roster) {
                if (! $roster->is_day_off) {
                    $days++;
                }
                continue;
            }
            if (! in_array($date->dayOfWeekIso, [6, 7], true)) {
                $days++;
            }
        }

        return (float) $days;
    }

    /**
     * Memvalidasi aturan pengajuan: tanggal, tumpang tindih, batas H-3 / retroaktif H+3,
     * wajib surat dokter mulai hari ke-2, dan kecukupan saldo.
     *
     * @throws ValidationException
     */
    public function validateLeaveSubmission(
        Employee $employee,
        LeaveType $leaveType,
        string $startDate,
        string $endDate,
        bool $hasAttachment,
        ?int $ignoreRequestId = null,
    ): float {
        $start = Carbon::parse($startDate, self::TIMEZONE)->startOfDay();
        $end = Carbon::parse($endDate, self::TIMEZONE)->startOfDay();
        $today = now(self::TIMEZONE)->startOfDay();

        if ($end->lt($start)) {
            throw ValidationException::withMessages([
                'end_date' => 'Tanggal selesai tidak boleh sebelum tanggal mulai.',
            ]);
        }

        // Batas pengajuan H-N / retroaktif H+M (Keputusan A4)
        $diffDaysFromToday = (int) $today->diffInDays($start, false);
        if ($diffDaysFromToday < 0) {
            if (! $leaveType->allow_retroactive) {
                throw ValidationException::withMessages([
                    'start_date' => "Pengajuan {$leaveType->name} tidak boleh mundur tanggal (retroaktif).",
                ]);
            }
            if (abs($diffDaysFromToday) > (int) $leaveType->max_retroactive_days) {
                throw ValidationException::withMessages([
                    'start_date' => "Pengajuan retroaktif {$leaveType->name} maksimal {$leaveType->max_retroactive_days} hari ke belakang (H+{$leaveType->max_retroactive_days}).",
                ]);
            }
        } elseif ($leaveType->min_notice_days > 0 && $diffDaysFromToday < (int) $leaveType->min_notice_days) {
            throw ValidationException::withMessages([
                'start_date' => "Pengajuan {$leaveType->name} minimal {$leaveType->min_notice_days} hari sebelumnya (H-{$leaveType->min_notice_days}).",
            ]);
        }

        // Cek tumpang tindih dengan pengajuan aktif lainnya
        $overlap = LeaveRequest::where('employee_id', $employee->id)
            ->when($ignoreRequestId, fn ($q) => $q->where('id', '!=', $ignoreRequestId))
            ->whereIn('status', ['diajukan', 'menunggu_hr', 'disetujui', 'menunggu_pembatalan'])
            ->where('start_date', '<=', $end->toDateString())
            ->where('end_date', '>=', $start->toDateString())
            ->exists();

        if ($overlap) {
            throw ValidationException::withMessages([
                'start_date' => 'Terdapat pengajuan cuti/izin/sakit lain yang tanggalnya tumpang tindih.',
            ]);
        }

        $totalDays = $this->countWorkingDays($employee, $startDate, $endDate);
        if ($totalDays <= 0) {
            throw ValidationException::withMessages([
                'start_date' => 'Rentang tanggal yang dipilih tidak mengandung hari kerja aktif.',
            ]);
        }

        // Wajib surat dokter mulai hari ke-2 (Keputusan A3: sakit > 1 hari)
        if ($leaveType->requires_attachment && $totalDays > (int) $leaveType->attachment_required_after_days && ! $hasAttachment) {
            $afterDay = (int) $leaveType->attachment_required_after_days + 1;
            throw ValidationException::withMessages([
                'attachment' => "Pengajuan {$leaveType->name} mulai hari ke-{$afterDay} ({$totalDays} hari) wajib melampirkan bukti / surat dokter.",
            ]);
        }

        // Cek kecukupan saldo (saldo tidak boleh minus kecuali diizinkan)
        if ($leaveType->deducts_balance && ! $leaveType->allow_negative_balance) {
            $balance = $this->ensureBalance($employee, $leaveType, (int) $start->year);
            $available = $balance->availableDays($start->toDateString());
            if ($totalDays > $available) {
                throw ValidationException::withMessages([
                    'total_days' => "Saldo {$leaveType->name} tidak mencukupi. Tersisa {$available} hari, diajukan {$totalDays} hari.",
                ]);
            }
        }

        return $totalDays;
    }

    /**
     * Menentukan apakah karyawan memiliki Supervisor aktif untuk approval lapis 1.
     */
    public function hasSupervisorApprover(Employee $employee): bool
    {
        return User::whereIn('role', [UserRole::CONTROL_ROOM->value, UserRole::COMMAND_CENTER->value])
            ->where('is_active', true)
            ->get()
            ->contains(fn (User $u) => Employee::visibleTo($u)->whereKey($employee->id)->exists()
                && (int) $u->employee_id !== (int) $employee->id);
    }

    public function notifyApproversForLeave(LeaveRequest $req, string $step): void
    {
        $employee = $req->employee;
        $recipientIds = [];

        if ($step === 'supervisor') {
            $recipientIds = User::whereIn('role', [UserRole::CONTROL_ROOM->value, UserRole::COMMAND_CENTER->value])
                ->where('is_active', true)
                ->get()
                ->filter(fn (User $u) => Employee::visibleTo($u)->whereKey($employee->id)->exists()
                    && (int) $u->employee_id !== (int) $employee->id)
                ->pluck('id')
                ->all();
        } else {
            $recipientIds = User::whereIn('role', [UserRole::HR->value, UserRole::SUPER_ADMIN->value])
                ->where('is_active', true)
                ->pluck('id')
                ->all();
        }

        foreach (array_unique($recipientIds) as $uid) {
            AppNotification::create([
                'user_id' => $uid,
                'type' => 'leave_approval_needed',
                'title' => 'Pengajuan Perlu Persetujuan',
                'message' => "{$employee->full_name} mengajukan {$req->leaveType->name} ({$req->start_date->format('d/m/Y')} s.d. {$req->end_date->format('d/m/Y')}).",
                'data' => ['leave_request_id' => $req->id],
                'created_at' => now(),
            ]);
        }
    }

    /**
     * Memproses keputusan approval berjenjang (Supervisor -> HR) atau pembatalan.
     * Saldo berkurang TEPAT saat disetujui final; kembali saat pembatalan disetujui final.
     */
    public function processDecision(LeaveRequest $req, User $approver, string $decision, ?string $notes = null): LeaveRequest
    {
        return DB::transaction(function () use ($req, $approver, $decision, $notes) {
            $locked = LeaveRequest::with(['employee', 'leaveType'])->whereKey($req->id)->lockForUpdate()->firstOrFail();
            $currentStep = $locked->current_step;
            $status = $locked->status;

            // Alur pembatalan pengajuan yang sudah disetujui
            if ($status === 'menunggu_pembatalan') {
                $stepName = $currentStep === 'supervisor' ? 'pembatalan_supervisor' : 'pembatalan_hr';
                ApprovalLog::create([
                    'approvable_type' => 'LeaveRequest',
                    'approvable_id' => $locked->id,
                    'step' => $stepName,
                    'decision' => $decision,
                    'approver_id' => $approver->id,
                    'notes' => $notes,
                    'created_at' => now(),
                ]);

                if ($decision === 'ditolak') {
                    // Pembatalan ditolak -> kembali ke status disetujui
                    $locked->update(['status' => 'disetujui', 'current_step' => 'selesai']);
                } elseif ($currentStep === 'supervisor' && $locked->leaveType->requires_hr_approval) {
                    $locked->update(['current_step' => 'hr']);
                } else {
                    // Pembatalan disetujui final -> kembalikan saldo & hitung ulang absensi
                    $this->refundBalanceIfDeducted($locked, $approver);
                    $locked->update(['status' => 'dibatalkan', 'current_step' => 'selesai', 'finalized_at' => now()]);
                    $this->syncAttendanceDays($locked);
                }

                $this->notifyOwner($locked, "Pembatalan {$locked->leaveType->name}: {$decision}");
                return $locked;
            }

            // Alur approval pengajuan baru
            $stepName = $currentStep === 'supervisor' ? 'supervisor' : 'hr';
            ApprovalLog::create([
                'approvable_type' => 'LeaveRequest',
                'approvable_id' => $locked->id,
                'step' => $stepName,
                'decision' => $decision,
                'approver_id' => $approver->id,
                'notes' => $notes,
                'created_at' => now(),
            ]);

            if ($decision === 'ditolak') {
                // Ditolak -> saldo TIDAK berubah
                $locked->update(['status' => 'ditolak', 'current_step' => 'selesai', 'finalized_at' => now()]);
                $this->notifyOwner($locked, "Pengajuan {$locked->leaveType->name} ditolak.");
                return $locked;
            }

            // Lapis 1 (Supervisor) disetujui -> teruskan ke HR jika memerlukan approval HR
            if ($currentStep === 'supervisor' && $locked->leaveType->requires_hr_approval) {
                $locked->update(['status' => 'menunggu_hr', 'current_step' => 'hr']);
                $this->notifyApproversForLeave($locked, 'hr');
                return $locked;
            }

            // Approval final (HR atau 1 lapis) -> cek ulang saldo & potong tepat saat disetujui!
            if ($locked->leaveType->deducts_balance) {
                $year = (int) $locked->start_date->year;
                $balance = LeaveBalance::where('employee_id', $locked->employee_id)
                    ->where('leave_type_id', $locked->leave_type_id)
                    ->where('year', $year)
                    ->lockForUpdate()
                    ->first() ?? $this->ensureBalance($locked->employee, $locked->leaveType, $year, $approver);

                $available = $balance->availableDays($locked->start_date->toDateString());
                if (! $locked->leaveType->allow_negative_balance && $locked->total_days > $available) {
                    throw ValidationException::withMessages([
                        'decision' => "Tidak dapat menyetujui karena saldo tersisa ({$available} hari) kurang dari {$locked->total_days} hari.",
                    ]);
                }

                $newUsed = round((float) $balance->used_days + (float) $locked->total_days, 2);
                $balance->update(['used_days' => $newUsed]);

                LeaveBalanceLog::create([
                    'leave_balance_id' => $balance->id,
                    'change_type' => 'pemakaian',
                    'amount' => -1 * (float) $locked->total_days,
                    'balance_after' => $balance->fresh()->availableDays($locked->start_date->toDateString()),
                    'reference_type' => 'LeaveRequest',
                    'reference_id' => $locked->id,
                    'notes' => "Pemakaian {$locked->leaveType->name} disetujui ({$locked->start_date->format('d/m/Y')}–{$locked->end_date->format('d/m/Y')})",
                    'created_by' => $approver->id,
                    'created_at' => now(),
                ]);
            }

            $locked->update(['status' => 'disetujui', 'current_step' => 'selesai', 'finalized_at' => now()]);
            $this->syncAttendanceDays($locked);
            $this->notifyOwner($locked, "Pengajuan {$locked->leaveType->name} disetujui.");

            AuditLogger::log(
                action: 'leave_approved',
                auditable: $locked,
                newValues: ['status' => 'disetujui', 'total_days' => $locked->total_days],
                description: "Menyetujui {$locked->leaveType->name} {$locked->employee->full_name} ({$locked->total_days} hari)",
                actor: $approver,
            );

            return $locked;
        });
    }

    private function refundBalanceIfDeducted(LeaveRequest $req, User $approver): void
    {
        if (! $req->leaveType->deducts_balance) {
            return;
        }

        $balance = LeaveBalance::where('employee_id', $req->employee_id)
            ->where('leave_type_id', $req->leave_type_id)
            ->where('year', (int) $req->start_date->year)
            ->lockForUpdate()
            ->first();

        if (! $balance) {
            return;
        }

        $newUsed = max(0.0, round((float) $balance->used_days - (float) $req->total_days, 2));
        $balance->update(['used_days' => $newUsed]);

        LeaveBalanceLog::create([
            'leave_balance_id' => $balance->id,
            'change_type' => 'pembatalan',
            'amount' => (float) $req->total_days,
            'balance_after' => $balance->fresh()->availableDays($req->start_date->toDateString()),
            'reference_type' => 'LeaveRequest',
            'reference_id' => $req->id,
            'notes' => "Pengembalian saldo akibat pembatalan #{$req->id} disetujui",
            'created_by' => $approver->id,
            'created_at' => now(),
        ]);
    }

    /**
     * Integrasi otomatis ke status harian Tahap 2 (attendance_daily_summaries).
     */
    public function syncAttendanceDays(LeaveRequest $req): void
    {
        $attendanceService = app(AttendanceService::class);
        $period = CarbonPeriod::create($req->start_date, $req->end_date);
        foreach ($period as $date) {
            $attendanceService->recalculateDailySummary($req->employee_id, $date->toDateString());
        }
    }

    private function notifyOwner(LeaveRequest $req, string $title): void
    {
        $ownerUserId = User::where('employee_id', $req->employee_id)->value('id');
        if (! $ownerUserId) {
            return;
        }

        AppNotification::create([
            'user_id' => $ownerUserId,
            'type' => 'leave_decision',
            'title' => $title,
            'message' => "{$req->leaveType->name} ({$req->start_date->format('d/m/Y')} s.d. {$req->end_date->format('d/m/Y')}) berstatus {$req->status}.",
            'data' => ['leave_request_id' => $req->id],
            'created_at' => now(),
        ]);
    }
}
