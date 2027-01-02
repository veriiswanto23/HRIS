<?php

namespace App\Http\Controllers;

use App\Enums\UserRole;
use App\Models\ApprovalLog;
use App\Models\CompanySetting;
use App\Models\Employee;
use App\Models\OvertimePeriodLock;
use App\Models\OvertimeRequest;
use App\Services\AuditLogger;
use App\Services\OvertimeService;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as HttpResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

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
            'signedFormUploader:id,name',
            'approvalLogs.approver:id,name',
        ]);

        if ($user->role->isFieldEmployee()) {
            $query->where('employee_id', $user->employee_id ?? 0);
        } elseif ($user->role->isScopedSupervisor()) {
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
                    'has_signed_form' => ! empty($ot->signed_form_path),
                    'signed_form_name' => $ot->signed_form_original_name,
                    'signed_form_mime' => $ot->signed_form_mime,
                    'signed_form_size' => $ot->signed_form_size,
                    'signed_form_uploaded_at' => $ot->signed_form_uploaded_at?->timezone('Asia/Jakarta')->format('d/m/Y H:i'),
                    'signed_form_uploader_name' => $ot->signedFormUploader?->name,
                    'can_upload_signed_form' => $this->canUploadSignedForm($user, $ot),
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

    /**
     * Unduh formulir Perintah & Pengajuan Lembur (SPL) ber-Kop Surat.
     * Jika yang mengunduh memiliki data karyawan, Bagian A & nama pemohon otomatis terisi.
     */
    public function downloadBlankForm(Request $request): HttpResponse
    {
        $user = $request->user();
        $employee = null;
        if ($user?->employee_id) {
            $employee = Employee::with([
                'position',
                'department',
                'directSupervisor',
                'activePlacement.region',
                'activePlacement.site.supervisor',
                'activePlacement.office',
            ])->find($user->employee_id);
        }

        $company = CompanySetting::current();
        $formLocation = $this->resolveFormLocation($employee, $company);

        $pdf = Pdf::loadView('pdf.overtime-form', [
            'company' => $company,
            'overtime' => null,
            'employee' => $employee,
            'actualMinutes' => null,
            'formLocation' => $formLocation,
            'terminalSupervisorName' => $this->resolveTerminalSupervisorName($employee),
            'docNumber' => 'SPL/'.now('Asia/Jakarta')->format('Y/m').'/________',
        ])->setPaper('a4');

        $filename = $employee
            ? sprintf('form-lembur-%s.pdf', $employee->employee_number)
            : 'form-lembur-kosong.pdf';

        return $pdf->download($filename);
    }

    /**
     * Unduh Formulir Perintah & Pengajuan Lembur (PDF) yang sudah terisi sesuai pengajuan.
     */
    public function downloadForm(Request $request, OvertimeRequest $overtimeRequest): HttpResponse
    {
        $user = $request->user();
        abort_unless($this->canAccessRequest($user, $overtimeRequest), 403, 'Anda tidak berhak mengunduh form lembur ini.');

        $overtimeRequest->load([
            'employee.position',
            'employee.department',
            'employee.directSupervisor',
            'employee.activePlacement.region',
            'employee.activePlacement.site.supervisor',
            'employee.activePlacement.office',
        ]);

        $company = CompanySetting::current();
        $date = Carbon::parse($overtimeRequest->work_date, OvertimeService::TIMEZONE);
        $docNumber = sprintf('SPL/%s/%s/%04d', $date->format('Y'), $date->format('m'), $overtimeRequest->id);
        $actualMinutes = $overtimeRequest->actual_minutes ?? $this->overtimeService->computeActualMinutes($overtimeRequest);
        $formLocation = $this->resolveFormLocation($overtimeRequest->employee, $company);

        $pdf = Pdf::loadView('pdf.overtime-form', [
            'company' => $company,
            'overtime' => $overtimeRequest,
            'employee' => $overtimeRequest->employee,
            'actualMinutes' => $actualMinutes,
            'formLocation' => $formLocation,
            'terminalSupervisorName' => $this->resolveTerminalSupervisorName($overtimeRequest->employee),
            'docNumber' => $docNumber,
        ])->setPaper('a4');

        $filename = sprintf(
            'form-lembur-%s-%s.pdf',
            $overtimeRequest->employee?->employee_number ?? $overtimeRequest->id,
            $date->format('Y-m-d'),
        );

        return $pdf->download($filename);
    }

    /**
     * Unggah formulir lembur yang sudah ditandatangani (PDF/JPG/PNG/WebP maks. 5 MB, penyimpanan privat).
     */
    public function uploadSignedForm(Request $request, OvertimeRequest $overtimeRequest): RedirectResponse
    {
        $user = $request->user();
        abort_unless($this->canUploadSignedForm($user, $overtimeRequest), 403, 'Anda tidak berwenang mengunggah form lembur untuk pengajuan ini.');

        $request->validate([
            'signed_form' => ['required', 'file', 'mimes:pdf,jpg,jpeg,png,webp', 'max:5120'],
        ], [
            'signed_form.required' => 'Silakan pilih file formulir lembur yang sudah ditandatangani.',
            'signed_form.mimes' => 'Format file harus PDF, JPG, JPEG, PNG, atau WebP.',
            'signed_form.max' => 'Ukuran file maksimal 5 MB.',
        ]);

        $file = $request->file('signed_form');
        $ext = strtolower($file->getClientOriginalExtension() ?: $file->guessExtension() ?: 'pdf');
        $newPath = sprintf('overtime-forms/%s/%s.%s', now('Asia/Jakarta')->format('Y-m'), Str::uuid()->toString(), $ext);

        Storage::disk('local')->put($newPath, file_get_contents($file->getRealPath()));

        $oldPath = $overtimeRequest->signed_form_path;
        $originalName = $file->getClientOriginalName();

        $overtimeRequest->update([
            'signed_form_path' => $newPath,
            'signed_form_original_name' => $originalName,
            'signed_form_mime' => $file->getMimeType() ?: 'application/octet-stream',
            'signed_form_size' => (int) $file->getSize(),
            'signed_form_uploaded_by' => $user->id,
            'signed_form_uploaded_at' => now(),
        ]);

        if ($oldPath && $oldPath !== $newPath && Storage::disk('local')->exists($oldPath)) {
            Storage::disk('local')->delete($oldPath);
        }

        AuditLogger::log(
            action: 'overtime_signed_form_uploaded',
            auditable: $overtimeRequest,
            oldValues: $oldPath ? ['signed_form_path' => $oldPath] : null,
            newValues: ['signed_form_original_name' => $originalName, 'signed_form_mime' => $overtimeRequest->signed_form_mime, 'signed_form_size' => $overtimeRequest->signed_form_size],
            description: "Mengunggah form lembur bertanda tangan untuk pengajuan #{$overtimeRequest->id}",
            actor: $user,
        );

        return back()->with('success', 'Form lembur yang sudah ditandatangani berhasil diunggah.');
    }

    /**
     * Lihat / unduh file form lembur bertanda tangan dari penyimpanan privat (anti-IDOR).
     */
    public function downloadSignedForm(Request $request, OvertimeRequest $overtimeRequest): StreamedResponse
    {
        $user = $request->user();
        abort_unless($this->canAccessRequest($user, $overtimeRequest), 403, 'Anda tidak berhak membuka form lembur ini.');
        abort_unless($overtimeRequest->signed_form_path && Storage::disk('local')->exists($overtimeRequest->signed_form_path), 404, 'File form lembur bertanda tangan belum tersedia.');

        $safeName = $overtimeRequest->signed_form_original_name
            ? preg_replace('/[^A-Za-z0-9._-]/', '_', $overtimeRequest->signed_form_original_name)
            : basename($overtimeRequest->signed_form_path);

        return Storage::disk('local')->response($overtimeRequest->signed_form_path, $safeName, [
            'Content-Type' => $overtimeRequest->signed_form_mime ?: 'application/octet-stream',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store, max-age=0',
        ]);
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

    private function canAccessRequest($user, OvertimeRequest $ot): bool
    {
        if ($user->role->hasGlobalVisibility()) {
            return true;
        }

        if ($user->employee_id && (int) $user->employee_id === (int) $ot->employee_id) {
            return true;
        }

        if ($user->role->isScopedSupervisor()) {
            return Employee::visibleTo($user)->whereKey($ot->employee_id)->exists();
        }

        return false;
    }

    private function canUploadSignedForm($user, OvertimeRequest $ot): bool
    {
        if ($ot->is_locked || $ot->status === 'ditolak') {
            return false;
        }

        if ($user->hasRole(UserRole::SUPER_ADMIN, UserRole::HR)) {
            return true;
        }

        if ($user->employee_id && (int) $user->employee_id === (int) $ot->employee_id) {
            return true;
        }

        if ($user->role->isScopedSupervisor()) {
            return Employee::visibleTo($user)->whereKey($ot->employee_id)->exists();
        }

        return false;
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
            return $user->role->isScopedSupervisor()
                && Employee::visibleTo($user)->whereKey($ot->employee_id)->exists();
        }

        if ($ot->current_step === 'hr') {
            return $user->hasRole(UserRole::HR, UserRole::SUPER_ADMIN);
        }

        return false;
    }

    /**
     * Tentukan nama kota/lokasi tanggal tanda tangan dari alamat site/penempatan karyawan.
     */
    private function resolveFormLocation(?Employee $employee, CompanySetting $company): string
    {
        $rawAddress = trim((string) (
            $employee?->activePlacement?->site?->address
            ?: $employee?->activePlacement?->office?->address
            ?: ''
        ));

        if ($rawAddress !== '') {
            $provinces = [
                'aceh', 'sumatera utara', 'sumatera barat', 'riau', 'kepulauan riau', 'jambi',
                'sumatera selatan', 'kepulauan bangka belitung', 'bengkulu', 'lampung',
                'dki jakarta', 'jawa barat', 'jawa tengah', 'di yogyakarta', 'yogyakarta',
                'jawa timur', 'banten', 'bali', 'nusa tenggara barat', 'ntb',
                'nusa tenggara timur', 'ntt', 'kalimantan barat', 'kalimantan tengah',
                'kalimantan selatan', 'kalimantan timur', 'kalimantan utara',
                'sulawesi utara', 'sulawesi tengah', 'sulawesi selatan', 'sulawesi tenggara',
                'gorontalo', 'sulawesi barat', 'maluku', 'maluku utara', 'papua', 'papua barat',
            ];

            $parts = array_values(array_filter(array_map('trim', explode(',', $rawAddress))));
            if (count($parts) > 1 && in_array(mb_strtolower(end($parts)), $provinces, true)) {
                array_pop($parts);
            }

            if (count($parts) >= 2 && preg_match('/^(jl\.?|jalan|kawasan|komp\.?|komplek|rt\.?|rw\.?)\b/i', $parts[0])) {
                return (string) end($parts);
            }

            if (! empty($parts)) {
                return implode(', ', $parts);
            }
        }

        if ($employee?->activePlacement?->region?->name) {
            return (string) $employee->activePlacement->region->name;
        }

        return $company->city ?: 'Surabaya';
    }

    /**
     * Nama Pengawas Terminal untuk kolom tanda tangan "Mengetahui".
     */
    private function resolveTerminalSupervisorName(?Employee $employee): ?string
    {
        if ($employee?->directSupervisor?->full_name) {
            return $employee->directSupervisor->full_name;
        }

        $siteSupervisorName = $employee?->activePlacement?->site?->supervisor?->name;
        if (! $siteSupervisorName) {
            return null;
        }

        // Bersihkan label contoh/role dalam tanda kurung agar nama pada garis TTD lebih rapi
        return trim((string) preg_replace('/\s*\([^)]*\)\s*/', ' ', str_replace('[CONTOH]', '', $siteSupervisorName)));
    }
}
