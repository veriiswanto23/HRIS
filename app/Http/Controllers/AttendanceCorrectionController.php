<?php

namespace App\Http\Controllers;

use App\Enums\UserRole;
use App\Models\AppNotification;
use App\Models\AttendanceCorrection;
use App\Models\Employee;
use App\Models\User;
use App\Services\AttendanceService;
use App\Services\AuditLogger;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AttendanceCorrectionController extends Controller
{
    public function __construct(
        private readonly AttendanceService $attendanceService,
    ) {}

    public function index(Request $request): Response
    {
        $user = $request->user();

        $query = AttendanceCorrection::query()->with([
            'employee:id,employee_number,full_name',
            'reviewer:id,name',
        ]);

        if ($user->role->isFieldEmployee()) {
            $query->where('employee_id', $user->employee_id ?? 0);
        } elseif ($user->role->isScopedSupervisor()) {
            $visibleIds = Employee::visibleTo($user)->pluck('id')->all();
            $query->whereIn('employee_id', empty($visibleIds) ? [0] : $visibleIds);
        }

        $corrections = $query
            ->orderByDesc('created_at')
            ->paginate(15)
            ->withQueryString()
            ->through(fn (AttendanceCorrection $c) => [
                'id' => $c->id,
                'employee_id' => $c->employee_id,
                'employee_number' => $c->employee?->employee_number,
                'employee_name' => $c->employee?->full_name,
                'work_date' => $c->work_date?->format('Y-m-d'),
                'type' => $c->type,
                'requested_time' => $c->requested_time?->timezone(AttendanceService::TIMEZONE)->format('d/m/Y H:i'),
                'requested_status' => $c->requested_status,
                'reason' => $c->reason,
                'has_attachment' => $c->attachment_path !== null,
                'attachment_url' => $c->attachment_path ? route('corrections.attachment', $c->id) : null,
                'status' => $c->status,
                'reviewer_name' => $c->reviewer?->name,
                'reviewed_at' => $c->reviewed_at?->timezone(AttendanceService::TIMEZONE)->format('d/m/Y H:i'),
                'review_notes' => $c->review_notes,
            ]);

        return Inertia::render('Attendance/Corrections', [
            'corrections' => $corrections,
            'canSubmit' => $user->employee_id !== null,
            'canReview' => $user->hasRole(UserRole::SUPER_ADMIN, UserRole::HR, UserRole::CONTROL_ROOM, UserRole::COMMAND_CENTER),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user->employee_id !== null, 403, 'Akun Anda belum terhubung dengan data karyawan.');

        $validated = $request->validate([
            'work_date' => ['required', 'date', 'before_or_equal:today'],
            'type' => ['required', 'in:clock_in,clock_out,ubah_status'],
            'requested_clock_time' => ['nullable', 'required_if:type,clock_in,clock_out', 'date_format:H:i'],
            'requested_status' => ['nullable', 'required_if:type,ubah_status', 'in:hadir,terlambat,libur'],
            'reason' => ['required', 'string', 'min:5', 'max:1000'],
            'attachment' => ['nullable', 'file', 'mimes:jpg,jpeg,png,webp,pdf', 'max:4096'],
        ], [
            'work_date.before_or_equal' => 'Tanggal koreksi tidak boleh di masa depan.',
            'reason.min' => 'Alasan koreksi minimal 5 karakter.',
        ]);

        $requestedTime = null;
        if (in_array($validated['type'], ['clock_in', 'clock_out'], true) && ! empty($validated['requested_clock_time'])) {
            $requestedTime = Carbon::parse($validated['work_date'].' '.$validated['requested_clock_time'], AttendanceService::TIMEZONE);
        }

        $attachmentPath = null;
        $attachmentMime = null;
        if ($request->hasFile('attachment')) {
            $file = $request->file('attachment');
            $ext = strtolower($file->getClientOriginalExtension() ?: 'jpg');
            $attachmentPath = sprintf('attendance-corrections/%s/%s.%s', date('Y-m'), Str::uuid()->toString(), $ext);
            Storage::disk('local')->put($attachmentPath, file_get_contents($file->getRealPath()));
            $attachmentMime = $file->getMimeType();
        }

        $correction = AttendanceCorrection::create([
            'employee_id' => $user->employee_id,
            'work_date' => $validated['work_date'],
            'type' => $validated['type'],
            'requested_time' => $requestedTime,
            'requested_status' => $validated['type'] === 'ubah_status' ? $validated['requested_status'] : null,
            'reason' => $validated['reason'],
            'attachment_path' => $attachmentPath,
            'attachment_mime' => $attachmentMime,
            'status' => 'menunggu',
        ]);

        AuditLogger::log(
            action: 'correction_requested',
            auditable: $correction,
            newValues: [
                'employee_id' => $correction->employee_id,
                'work_date' => $validated['work_date'],
                'type' => $validated['type'],
                'requested_time' => $requestedTime?->toIso8601String(),
                'reason' => $validated['reason'],
            ],
            description: "Pengajuan koreksi absensi tanggal {$validated['work_date']}",
            actor: $user,
        );

        return back()->with('success', 'Pengajuan koreksi absensi berhasil dikirim.');
    }

    public function attachment(Request $request, AttendanceCorrection $correction): StreamedResponse
    {
        Gate::authorize('viewCorrection', $correction);

        abort_unless($correction->attachment_path && Storage::disk('local')->exists($correction->attachment_path), 404);

        return Storage::disk('local')->response($correction->attachment_path, null, [
            'Content-Type' => $correction->attachment_mime ?: 'application/octet-stream',
            'Cache-Control' => 'private, no-store, max-age=0',
        ]);
    }

    public function review(Request $request, AttendanceCorrection $correction): RedirectResponse
    {
        Gate::authorize('reviewCorrection', $correction);

        if ($correction->status !== 'menunggu') {
            return back()->with('error', 'Pengajuan koreksi ini sudah diproses.');
        }

        $validated = $request->validate([
            'decision' => ['required', 'in:disetujui,ditolak'],
            'review_notes' => ['nullable', 'string', 'max:500'],
        ]);

        $user = $request->user();

        DB::transaction(function () use ($correction, $validated, $user) {
            $correction->update([
                'status' => $validated['decision'],
                'reviewed_by' => $user->id,
                'reviewed_at' => now(),
                'review_notes' => $validated['review_notes'] ?? null,
            ]);

            // Record asli attendance_records TIDAK PERNAH ditimpa;
            // hanya rekap attendance_daily_summaries yang dihitung ulang bila disetujui.
            if ($validated['decision'] === 'disetujui') {
                $this->attendanceService->recalculateDailySummary(
                    $correction->employee_id,
                    $correction->work_date->format('Y-m-d'),
                );
            }

            $ownerUserId = User::where('employee_id', $correction->employee_id)->value('id');
            if ($ownerUserId) {
                AppNotification::create([
                    'user_id' => $ownerUserId,
                    'type' => 'correction_reviewed',
                    'title' => 'Koreksi Absensi '.($validated['decision'] === 'disetujui' ? 'Disetujui' : 'Ditolak'),
                    'message' => "Pengajuan koreksi tanggal {$correction->work_date->format('d/m/Y')} telah {$validated['decision']}.",
                    'data' => ['correction_id' => $correction->id],
                    'created_at' => now(),
                ]);
            }

            AuditLogger::log(
                action: 'correction_'.$validated['decision'],
                auditable: $correction,
                oldValues: ['status' => 'menunggu'],
                newValues: ['status' => $validated['decision'], 'review_notes' => $validated['review_notes'] ?? null],
                description: "Koreksi absensi #{$correction->id} ({$correction->work_date->format('Y-m-d')}): {$validated['decision']}",
                actor: $user,
            );
        });

        return back()->with('success', "Pengajuan koreksi berhasil {$validated['decision']}.");
    }
}
