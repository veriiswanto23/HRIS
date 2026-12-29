<?php

namespace App\Http\Controllers;

use App\Enums\UserRole;
use App\Models\ApprovalLog;
use App\Models\Employee;
use App\Models\LeaveBalance;
use App\Models\LeaveRequest;
use App\Models\LeaveType;
use App\Services\AuditLogger;
use App\Services\LeaveService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class LeaveRequestController extends Controller
{
    public function __construct(
        private readonly LeaveService $leaveService,
    ) {}

    public function index(Request $request): Response
    {
        $user = $request->user();
        $year = (int) now('Asia/Jakarta')->year;
        $statusFilter = $request->string('status')->toString();

        // Saldo cuti milik user yang terhubung ke data karyawan
        $myBalances = [];
        if ($user->employee_id) {
            $myEmp = Employee::find($user->employee_id);
            if ($myEmp) {
                $balanceTypes = LeaveType::where('is_active', true)->where('deducts_balance', true)->get();
                foreach ($balanceTypes as $lt) {
                    $bal = $this->leaveService->ensureBalance($myEmp, $lt, $year, $user);
                    $myBalances[] = [
                        'id' => $bal->id,
                        'leave_type_name' => $lt->name,
                        'year' => $bal->year,
                        'entitlement_days' => (float) $bal->entitlement_days,
                        'carry_over_days' => (float) $bal->carry_over_days,
                        'carried_expires_at' => $bal->carried_expires_at?->format('Y-m-d'),
                        'used_days' => (float) $bal->used_days,
                        'available_days' => $bal->availableDays(),
                        'logs' => $bal->logs()->limit(8)->get()->map(fn ($l) => [
                            'id' => $l->id,
                            'change_type' => $l->change_type,
                            'amount' => (float) $l->amount,
                            'balance_after' => (float) $l->balance_after,
                            'notes' => $l->notes,
                            'created_at' => $l->created_at?->timezone('Asia/Jakarta')->format('d/m/Y H:i'),
                        ]),
                    ];
                }
            }
        }

        // Query pengajuan sesuai cakupan role
        $query = LeaveRequest::query()->with([
            'employee:id,employee_number,full_name',
            'leaveType:id,code,name,attendance_status,deducts_balance',
            'approvalLogs.approver:id,name',
        ]);

        if ($user->hasRole(UserRole::KARYAWAN)) {
            $query->where('employee_id', $user->employee_id ?? 0);
        } elseif ($user->hasRole(UserRole::SUPERVISOR)) {
            $visibleIds = Employee::visibleTo($user)->pluck('id')->all();
            $query->whereIn('employee_id', empty($visibleIds) ? [0] : $visibleIds);
        }

        $requests = $query
            ->when($statusFilter !== '', fn ($q) => $q->where('status', $statusFilter))
            ->orderByDesc('created_at')
            ->paginate(15)
            ->withQueryString()
            ->through(fn (LeaveRequest $r) => [
                'id' => $r->id,
                'employee_id' => $r->employee_id,
                'employee_number' => $r->employee?->employee_number,
                'employee_name' => $r->employee?->full_name,
                'leave_type_name' => $r->leaveType?->name,
                'attendance_status' => $r->leaveType?->attendance_status,
                'start_date' => $r->start_date?->format('Y-m-d'),
                'end_date' => $r->end_date?->format('Y-m-d'),
                'total_days' => (float) $r->total_days,
                'reason' => $r->reason,
                'has_attachment' => $r->attachment_path !== null,
                'attachment_url' => $r->attachment_path ? route('leaves.attachment', $r->id) : null,
                'status' => $r->status,
                'current_step' => $r->current_step,
                'cancellation_reason' => $r->cancellation_reason,
                'can_approve_now' => $this->canUserApproveNow($user, $r),
                'is_owner' => $user->employee_id !== null && (int) $user->employee_id === (int) $r->employee_id,
                'logs' => $r->approvalLogs->map(fn ($l) => [
                    'step' => $l->step,
                    'decision' => $l->decision,
                    'approver_name' => $l->approver?->name,
                    'notes' => $l->notes,
                    'created_at' => $l->created_at?->timezone('Asia/Jakarta')->format('d/m/Y H:i'),
                ]),
            ]);

        return Inertia::render('Leave/Index', [
            'requests' => $requests,
            'myBalances' => $myBalances,
            'leaveTypes' => LeaveType::where('is_active', true)->orderBy('name')->get(),
            'canSubmit' => $user->employee_id !== null,
            'filters' => ['status' => $statusFilter],
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user->employee_id !== null, 403, 'Akun Anda belum terhubung dengan data karyawan.');

        $validated = $request->validate([
            'leave_type_id' => ['required', 'exists:leave_types,id'],
            'start_date' => ['required', 'date'],
            'end_date' => ['required', 'date', 'after_or_equal:start_date'],
            'reason' => ['required', 'string', 'min:5', 'max:1000'],
            'as_draft' => ['boolean'],
            'attachment' => ['nullable', 'file', 'mimes:jpg,jpeg,png,webp,pdf', 'max:4096'],
        ]);

        $employee = Employee::findOrFail($user->employee_id);
        $leaveType = LeaveType::findOrFail($validated['leave_type_id']);
        $asDraft = (bool) ($validated['as_draft'] ?? false);
        $hasAttachment = $request->hasFile('attachment');

        $totalDays = $this->leaveService->validateLeaveSubmission(
            $employee,
            $leaveType,
            $validated['start_date'],
            $validated['end_date'],
            $hasAttachment,
        );

        $attachmentPath = null;
        $attachmentMime = null;
        if ($hasAttachment) {
            $file = $request->file('attachment');
            $ext = strtolower($file->getClientOriginalExtension() ?: 'pdf');
            $attachmentPath = sprintf('leave-attachments/%s/%s.%s', date('Y-m'), Str::uuid()->toString(), $ext);
            Storage::disk('local')->put($attachmentPath, file_get_contents($file->getRealPath()));
            $attachmentMime = $file->getMimeType();
        }

        $hasSpv = $this->leaveService->hasSupervisorApprover($employee);
        $initialStatus = $asDraft ? 'draft' : ($hasSpv ? 'diajukan' : 'menunggu_hr');
        $initialStep = $asDraft ? 'karyawan' : ($hasSpv ? 'supervisor' : 'hr');

        $leaveReq = DB::transaction(function () use ($employee, $leaveType, $validated, $totalDays, $attachmentPath, $attachmentMime, $initialStatus, $initialStep, $asDraft, $user) {
            $req = LeaveRequest::create([
                'employee_id' => $employee->id,
                'leave_type_id' => $leaveType->id,
                'start_date' => $validated['start_date'],
                'end_date' => $validated['end_date'],
                'total_days' => $totalDays,
                'reason' => $validated['reason'],
                'attachment_path' => $attachmentPath,
                'attachment_mime' => $attachmentMime,
                'status' => $initialStatus,
                'current_step' => $initialStep,
                'submitted_at' => $asDraft ? null : now(),
            ]);

            if (! $asDraft) {
                ApprovalLog::create([
                    'approvable_type' => 'LeaveRequest',
                    'approvable_id' => $req->id,
                    'step' => 'pengajuan',
                    'decision' => 'diajukan',
                    'approver_id' => $user->id,
                    'notes' => $validated['reason'],
                    'created_at' => now(),
                ]);
                $this->leaveService->notifyApproversForLeave($req, $initialStep);
            }

            AuditLogger::log(
                action: $asDraft ? 'leave_draft_created' : 'leave_submitted',
                auditable: $req,
                newValues: ['leave_type' => $leaveType->code, 'start_date' => $validated['start_date'], 'end_date' => $validated['end_date'], 'total_days' => $totalDays, 'status' => $initialStatus],
                description: "{$employee->full_name} mengajukan {$leaveType->name} ({$totalDays} hari)",
                actor: $user,
            );

            return $req;
        });

        return back()->with(
            'success',
            $asDraft
                ? 'Draft pengajuan cuti/izin berhasil disimpan.'
                : 'Pengajuan berhasil dikirim untuk persetujuan '.($initialStep === 'supervisor' ? 'Supervisor.' : 'HR.'),
        );
    }

    public function submitDraft(Request $request, LeaveRequest $leaveRequest): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user->employee_id && (int) $user->employee_id === (int) $leaveRequest->employee_id, 403);
        abort_unless($leaveRequest->status === 'draft', 422, 'Hanya draft yang dapat diajukan.');

        $employee = Employee::findOrFail($user->employee_id);
        $this->leaveService->validateLeaveSubmission(
            $employee,
            $leaveRequest->leaveType,
            $leaveRequest->start_date->format('Y-m-d'),
            $leaveRequest->end_date->format('Y-m-d'),
            $leaveRequest->attachment_path !== null,
            $leaveRequest->id,
        );

        $hasSpv = $this->leaveService->hasSupervisorApprover($employee);
        $nextStatus = $hasSpv ? 'diajukan' : 'menunggu_hr';
        $nextStep = $hasSpv ? 'supervisor' : 'hr';

        $leaveRequest->update(['status' => $nextStatus, 'current_step' => $nextStep, 'submitted_at' => now()]);
        $this->leaveService->notifyApproversForLeave($leaveRequest, $nextStep);

        return back()->with('success', 'Draft berhasil diajukan.');
    }

    public function requestCancellation(Request $request, LeaveRequest $leaveRequest): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user->employee_id && (int) $user->employee_id === (int) $leaveRequest->employee_id, 403);
        abort_unless($leaveRequest->status === 'disetujui', 422, 'Hanya pengajuan yang sudah disetujui yang dapat diajukan pembatalannya.');

        $validated = $request->validate([
            'cancellation_reason' => ['required', 'string', 'min:5', 'max:500'],
        ]);

        $employee = Employee::findOrFail($user->employee_id);
        $hasSpv = $this->leaveService->hasSupervisorApprover($employee);
        $nextStep = $hasSpv ? 'supervisor' : 'hr';

        $leaveRequest->update([
            'status' => 'menunggu_pembatalan',
            'current_step' => $nextStep,
            'cancellation_reason' => $validated['cancellation_reason'],
            'cancellation_requested_at' => now(),
        ]);

        ApprovalLog::create([
            'approvable_type' => 'LeaveRequest',
            'approvable_id' => $leaveRequest->id,
            'step' => 'pembatalan_pengajuan',
            'decision' => 'diajukan',
            'approver_id' => $user->id,
            'notes' => $validated['cancellation_reason'],
            'created_at' => now(),
        ]);

        $this->leaveService->notifyApproversForLeave($leaveRequest, $nextStep);

        return back()->with('success', 'Pengajuan pembatalan berhasil dikirim dan menunggu persetujuan.');
    }

    public function decide(Request $request, LeaveRequest $leaveRequest): RedirectResponse
    {
        $user = $request->user();
        abort_unless($this->canUserApproveNow($user, $leaveRequest), 403, 'Anda tidak berwenang memproses pengajuan ini.');

        $validated = $request->validate([
            'decision' => ['required', 'in:disetujui,ditolak'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        $this->leaveService->processDecision($leaveRequest, $user, $validated['decision'], $validated['notes'] ?? null);

        return back()->with('success', "Keputusan '{$validated['decision']}' berhasil disimpan.");
    }

    public function attachment(Request $request, LeaveRequest $leaveRequest): StreamedResponse
    {
        $user = $request->user();
        $isOwner = $user->employee_id && (int) $user->employee_id === (int) $leaveRequest->employee_id;
        $isHrOrAdmin = $user->hasRole(UserRole::SUPER_ADMIN, UserRole::HR);
        $isSpvInScope = $user->hasRole(UserRole::SUPERVISOR)
            && Employee::visibleTo($user)->whereKey($leaveRequest->employee_id)->exists();

        abort_unless($isOwner || $isHrOrAdmin || $isSpvInScope, 403, 'Anda tidak berhak membuka lampiran ini.');
        abort_unless($leaveRequest->attachment_path && Storage::disk('local')->exists($leaveRequest->attachment_path), 404);

        return Storage::disk('local')->response($leaveRequest->attachment_path, null, [
            'Content-Type' => $leaveRequest->attachment_mime ?: 'application/octet-stream',
            'Cache-Control' => 'private, no-store, max-age=0',
        ]);
    }

    /**
     * Kalender Tim per Site — TANPA data sensitif (alasan sakit & lampiran TIDAK ditampilkan ke tim!).
     */
    public function teamCalendar(Request $request): Response
    {
        $user = $request->user();
        $today = now('Asia/Jakarta')->toDateString();
        $in30Days = now('Asia/Jakarta')->addDays(30)->toDateString();

        $query = LeaveRequest::query()
            ->with([
                'employee:id,employee_number,full_name',
                'employee.activePlacement.site:id,code,name',
                'leaveType:id,name,attendance_status',
            ])
            ->where('status', 'disetujui')
            ->where('end_date', '>=', $today)
            ->where('start_date', '<=', $in30Days);

        if ($user->hasRole(UserRole::KARYAWAN) && $user->employee_id) {
            $myEmp = Employee::with('activePlacement')->find($user->employee_id);
            $mySiteId = $myEmp?->activePlacement?->site_id;
            $query->whereHas('employee.activePlacement', fn ($pq) => $mySiteId
                ? $pq->where('site_id', $mySiteId)
                : $pq->where('office_id', $myEmp?->activePlacement?->office_id ?? 0));
        } elseif ($user->hasRole(UserRole::SUPERVISOR)) {
            $visibleIds = Employee::visibleTo($user)->pluck('id')->all();
            $query->whereIn('employee_id', empty($visibleIds) ? [0] : $visibleIds);
        }

        // HANYA kirim nama, site, rentang tanggal, dan label umum (TIDAK PERNAH reason / attachment!)
        $events = $query->orderBy('start_date')->get()->map(fn (LeaveRequest $r) => [
            'id' => $r->id,
            'employee_name' => $r->employee?->full_name,
            'site_name' => $r->employee?->activePlacement?->site?->name ?? 'Kantor Pusat',
            'category_label' => $r->leaveType?->attendance_status === 'sakit' ? 'Tidak Hadir (Sakit)' : ($r->leaveType?->name ?? 'Cuti/Izin'),
            'start_date' => $r->start_date?->format('Y-m-d'),
            'end_date' => $r->end_date?->format('Y-m-d'),
            'total_days' => (float) $r->total_days,
        ]);

        return Inertia::render('Leave/Calendar', [
            'events' => $events,
            'from' => $today,
            'to' => $in30Days,
        ]);
    }

    private function canUserApproveNow($user, LeaveRequest $r): bool
    {
        if (! in_array($r->status, ['diajukan', 'menunggu_hr', 'menunggu_pembatalan'], true)) {
            return false;
        }

        // Karyawan TIDAK BISA menyetujui pengajuannya sendiri
        if ($user->employee_id && (int) $user->employee_id === (int) $r->employee_id) {
            return false;
        }

        if ($r->current_step === 'supervisor') {
            return $user->hasRole(UserRole::SUPERVISOR)
                && Employee::visibleTo($user)->whereKey($r->employee_id)->exists();
        }

        if ($r->current_step === 'hr') {
            return $user->hasRole(UserRole::HR, UserRole::SUPER_ADMIN);
        }

        return false;
    }
}
