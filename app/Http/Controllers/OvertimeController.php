<?php

namespace App\Http\Controllers;

use App\Enums\UserRole;
use App\Models\ApprovalLog;
use App\Models\Employee;
use App\Models\OvertimePeriodLock;
use App\Models\OvertimeRequest;
use App\Services\AuditLogger;
use App\Services\OvertimeService;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class OvertimeController extends Controller
{
    public function __construct(
        private readonly OvertimeService $overtimeService,
    ) {}

    public function index(Request $request): Response
    {
        $user = $request->user();
        $period = $request->string('period')->toString() ?: now('Asia/Jakarta')->format('Y-m');
        $isLockedPeriod = OvertimePeriodLock::where('period_month', $period)->exists();

        $query = OvertimeRequest::query()->with([
            'employee:id,employee_number,full_name',
            'approvalLogs.approver:id,name',
        ]);

        if ($user->hasRole(UserRole::KARYAWAN)) {
            $query->where('employee_id', $user->employee_id ?? 0);
        } elseif ($user->hasRole(UserRole::SUPERVISOR)) {
            $visibleIds = Employee::visibleTo($user)->pluck('id')->all();
            $query->whereIn('employee_id', empty($visibleIds) ? [0] : $visibleIds);
        }

        $requests = $query
            ->where('period_month', $period)
            ->orderByDesc('work_date')
            ->orderByDesc('id')
            ->paginate(15)
            ->withQueryString()
            ->through(function (OvertimeRequest $ot) use ($user) {
                $actual = $ot->actual_minutes ?? $this->overtimeService->computeActualMinutes($ot);
                $diff = $actual !== null ? ($actual - (int) $ot->planned_minutes) : null;

                return [
                    'id' => $ot->id,
                    'employee_id' => $ot->employee_id,
                    'employee_number' => $ot->employee?->employee_number,
                    'employee_name' => $ot->employee?->full_name,
                    'work_date' => $ot->work_date?->format('Y-m-d'),
                    'category' => $ot->category,
                    'planned_start' => $ot->planned_start?->timezone('Asia/Jakarta')->format('H:i'),
                    'planned_end' => $ot->planned_end?->timezone('Asia/Jakarta')->format('H:i'),
                    'planned_minutes' => (int) $ot->planned_minutes,
                    'actual_minutes' => $actual,
                    'diff_minutes' => $diff,
                    'approved_minutes' => $ot->approved_minutes !== null ? (int) $ot->approved_minutes : null,
                    'compensation_type' => $ot->compensation_type,
                    'reason' => $ot->reason,
                    'status' => $ot->status,
                    'current_step' => $ot->current_step,
                    'is_locked' => (bool) $ot->is_locked,
                    'can_approve_now' => $this->canApproveNow($user, $ot),
                ];
            });

        return Inertia::render('Overtime/Index', [
            'period' => $period,
            'isLockedPeriod' => $isLockedPeriod,
            'requests' => $requests,
            'canSubmit' => $user->employee_id !== null,
            'canLockPeriod' => $user->hasRole(UserRole::SUPER_ADMIN, UserRole::HR),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user->employee_id !== null, 403, 'Akun Anda belum terhubung dengan data karyawan.');

        $validated = $request->validate([
            'work_date' => ['required', 'date'],
            'start_time' => ['required', 'date_format:H:i'],
            'end_time' => ['required', 'date_format:H:i'],
            'compensation_type' => ['required', 'in:uang,ganti_libur'],
            'reason' => ['required', 'string', 'min:5', 'max:500'],
        ]);

        $employee = Employee::findOrFail($user->employee_id);
        $plannedStart = Carbon::parse($validated['work_date'].' '.$validated['start_time'], OvertimeService::TIMEZONE);
        $plannedEnd = Carbon::parse($validated['work_date'].' '.$validated['end_time'], OvertimeService::TIMEZONE);
        if ($plannedEnd->lte($plannedStart)) {
            $plannedEnd->addDay(); // mendukung lembur melewati tengah malam
        }

        $plannedMinutes = $this->overtimeService->validateSubmission(
            $employee,
            $validated['work_date'],
            $plannedStart,
            $plannedEnd,
            true,
        );

        $category = $this->overtimeService->resolveCategory($employee, $validated['work_date']);
        $hasSpv = $this->overtimeService->hasSupervisorApprover($employee);
        $initialStatus = $hasSpv ? 'diajukan' : 'menunggu_hr';
        $initialStep = $hasSpv ? 'supervisor' : 'hr';

        $ot = OvertimeRequest::create([
            'employee_id' => $employee->id,
            'work_date' => $validated['work_date'],
            'period_month' => Carbon::parse($validated['work_date'], OvertimeService::TIMEZONE)->format('Y-m'),
            'category' => $category,
            'planned_start' => $plannedStart,
            'planned_end' => $plannedEnd,
            'planned_minutes' => $plannedMinutes,
            'compensation_type' => $validated['compensation_type'],
            'reason' => $validated['reason'],
            'status' => $initialStatus,
            'current_step' => $initialStep,
            'submitted_at' => now(),
        ]);

        ApprovalLog::create([
            'approvable_type' => 'OvertimeRequest',
            'approvable_id' => $ot->id,
            'step' => 'pengajuan',
            'decision' => 'diajukan',
            'approver_id' => $user->id,
            'notes' => $validated['reason'],
            'created_at' => now(),
        ]);

        AuditLogger::log('overtime_submitted', $ot, null, ['work_date' => $validated['work_date'], 'category' => $category, 'planned_minutes' => $plannedMinutes, 'compensation_type' => $validated['compensation_type']], "Pengajuan lembur {$employee->full_name}");

        return back()->with('success', "Pengajuan lembur ({$plannedMinutes} menit, kategori {$category}) berhasil dikirim.");
    }

    public function decide(Request $request, OvertimeRequest $overtimeRequest): RedirectResponse
    {
        $user = $request->user();
        abort_unless($this->canApproveNow($user, $overtimeRequest), 403, 'Anda tidak berwenang memproses pengajuan lembur ini.');

        $validated = $request->validate([
            'decision' => ['required', 'in:disetujui,ditolak'],
            'approved_minutes' => ['nullable', 'integer', 'min:0', 'max:240'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        $this->overtimeService->processDecision(
            $overtimeRequest,
            $user,
            $validated['decision'],
            $validated['approved_minutes'] ?? null,
            $validated['notes'] ?? null,
        );

        return back()->with('success', "Keputusan lembur '{$validated['decision']}' berhasil disimpan.");
    }

    public function lockPeriod(Request $request): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user->hasRole(UserRole::SUPER_ADMIN, UserRole::HR), 403);

        $validated = $request->validate([
            'period_month' => ['required', 'regex:/^\d{4}-\d{2}$/'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        $period = $validated['period_month'];

        DB::transaction(function () use ($period, $validated, $user) {
            OvertimePeriodLock::firstOrCreate(
                ['period_month' => $period],
                ['locked_by' => $user->id, 'locked_at' => now(), 'notes' => $validated['notes'] ?? null],
            );

            OvertimeRequest::where('period_month', $period)
                ->where('status', 'disetujui')
                ->update(['is_locked' => true]);

            AuditLogger::log('overtime_period_locked', 'OvertimePeriodLock', null, ['period_month' => $period], "Menutup dan mengunci periode lembur {$period}", actor: $user);
        });

        return back()->with('success', "Periode lembur {$period} telah ditutup dan jam lembur sah dikunci.");
    }

    private function canApproveNow($user, OvertimeRequest $ot): bool
    {
        if ($ot->is_locked || ! in_array($ot->status, ['diajukan', 'menunggu_hr'], true)) {
            return false;
        }

        if ($user->employee_id && (int) $user->employee_id === (int) $ot->employee_id) {
            return false;
        }

        if ($ot->current_step === 'supervisor') {
            return $user->hasRole(UserRole::SUPERVISOR)
                && Employee::visibleTo($user)->whereKey($ot->employee_id)->exists();
        }

        if ($ot->current_step === 'hr') {
            return $user->hasRole(UserRole::HR, UserRole::SUPER_ADMIN);
        }

        return false;
    }
}
