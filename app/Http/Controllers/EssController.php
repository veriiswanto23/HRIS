<?php

namespace App\Http\Controllers;

use App\Enums\UserRole;
use App\Models\Announcement;
use App\Models\CompanyDocument;
use App\Models\Employee;
use App\Models\ProfileChangeRequest;
use App\Services\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class EssController extends Controller
{
    public function profileRequests(Request $request): Response
    {
        $user = $request->user();

        $query = ProfileChangeRequest::with(['employee:id,employee_number,full_name', 'reviewer:id,name']);
        if (! $user->hasRole(UserRole::SUPER_ADMIN, UserRole::HR)) {
            $query->where('employee_id', $user->employee_id ?? 0);
        }

        return Inertia::render('Ess/ProfileRequests', [
            'requests' => $query->orderByDesc('created_at')->paginate(15)->withQueryString(),
            'canSubmit' => $user->employee_id !== null,
            'canApprove' => $user->hasRole(UserRole::SUPER_ADMIN, UserRole::HR),
        ]);
    }

    public function storeProfileRequest(Request $request): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user->employee_id !== null, 403);

        $validated = $request->validate([
            'phone' => ['nullable', 'string', 'max:40'],
            'address' => ['nullable', 'string', 'max:1000'],
            'reason' => ['required', 'string', 'min:5', 'max:500'],
        ]);

        $changes = array_filter([
            'phone' => $validated['phone'] ?? null,
            'address' => $validated['address'] ?? null,
        ], fn ($v) => $v !== null && trim($v) !== '');

        if (empty($changes)) {
            return back()->with('error', 'Isi minimal satu data yang ingin dikoreksi (nomor HP atau alamat).');
        }

        $employee = Employee::findOrFail($user->employee_id);
        ProfileChangeRequest::create([
            'employee_id' => $employee->id,
            'requested_changes' => $changes,
            'old_values' => $employee->only(array_keys($changes)),
            'reason' => $validated['reason'],
            'status' => 'menunggu',
        ]);

        return back()->with('success', 'Permintaan koreksi data pribadi dikirim dan menunggu persetujuan HR.');
    }

    public function reviewProfileRequest(Request $request, ProfileChangeRequest $profileChangeRequest): RedirectResponse
    {
        abort_unless($request->user()->hasRole(UserRole::SUPER_ADMIN, UserRole::HR), 403);

        $validated = $request->validate([
            'decision' => ['required', 'in:disetujui,ditolak'],
            'review_notes' => ['nullable', 'string', 'max:500'],
        ]);

        DB::transaction(function () use ($profileChangeRequest, $validated, $request) {
            if ($validated['decision'] === 'disetujui') {
                $emp = Employee::findOrFail($profileChangeRequest->employee_id);
                $emp->update($profileChangeRequest->requested_changes);
            }

            $profileChangeRequest->update([
                'status' => $validated['decision'],
                'reviewed_by' => $request->user()->id,
                'reviewed_at' => now(),
                'review_notes' => $validated['review_notes'] ?? null,
            ]);

            AuditLogger::log('profile_change_'.$validated['decision'], $profileChangeRequest, $profileChangeRequest->old_values, $profileChangeRequest->requested_changes, "Koreksi data pribadi #{$profileChangeRequest->id}: {$validated['decision']}");
        });

        return back()->with('success', "Permintaan koreksi data pribadi {$validated['decision']}.");
    }

    public function announcements(Request $request): Response
    {
        $canManage = $request->user()->hasRole(UserRole::SUPER_ADMIN, UserRole::HR);

        return Inertia::render('Ess/Announcements', [
            'announcements' => Announcement::with('publisher:id,name')
                ->where('is_published', true)
                ->orderByDesc('is_pinned')
                ->orderByDesc('published_at')
                ->get(),
            'documents' => CompanyDocument::with('uploader:id,name')->orderByDesc('created_at')->get(),
            'canManage' => $canManage,
        ]);
    }

    public function storeAnnouncement(Request $request): RedirectResponse
    {
        abort_unless($request->user()->hasRole(UserRole::SUPER_ADMIN, UserRole::HR), 403);

        $validated = $request->validate([
            'title' => ['required', 'string', 'max:200'],
            'content' => ['required', 'string', 'max:5000'],
            'category' => ['required', 'in:pengumuman,peraturan,kebijakan'],
            'is_pinned' => ['boolean'],
        ]);

        Announcement::create([
            ...$validated,
            'is_pinned' => (bool) ($validated['is_pinned'] ?? false),
            'is_published' => true,
            'published_by' => $request->user()->id,
            'published_at' => now(),
        ]);

        return back()->with('success', 'Pengumuman berhasil dipublikasikan.');
    }

    public function storeDocument(Request $request): RedirectResponse
    {
        abort_unless($request->user()->hasRole(UserRole::SUPER_ADMIN, UserRole::HR), 403);

        $validated = $request->validate([
            'title' => ['required', 'string', 'max:200'],
            'category' => ['required', 'in:peraturan,template_surat,sop'],
            'description' => ['nullable', 'string', 'max:500'],
            'file' => ['required', 'file', 'mimes:pdf,doc,docx,xlsx,png,jpg', 'max:8192'],
        ]);

        $file = $request->file('file');
        $path = 'company-documents/'.Str::uuid()->toString().'.'.strtolower($file->getClientOriginalExtension());
        Storage::disk('local')->put($path, file_get_contents($file->getRealPath()));

        CompanyDocument::create([
            'title' => $validated['title'],
            'category' => $validated['category'],
            'description' => $validated['description'] ?? null,
            'file_path' => $path,
            'file_name' => $file->getClientOriginalName(),
            'file_mime' => $file->getMimeType(),
            'file_size' => $file->getSize(),
            'uploaded_by' => $request->user()->id,
        ]);

        return back()->with('success', 'Dokumen perusahaan berhasil diunggah.');
    }

    public function downloadDocument(CompanyDocument $document): StreamedResponse
    {
        abort_unless(Storage::disk('local')->exists($document->file_path), 404);

        return Storage::disk('local')->download($document->file_path, $document->file_name);
    }
}
