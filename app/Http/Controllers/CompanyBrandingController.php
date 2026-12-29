<?php

namespace App\Http\Controllers;

use App\Enums\UserRole;
use App\Models\CompanySetting;
use App\Models\Employee;
use App\Services\AuditLogger;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class CompanyBrandingController extends Controller
{
    public function logo(): HttpResponse
    {
        $company = CompanySetting::current();
        abort_unless($company->logo_path && Storage::disk('local')->exists($company->logo_path), 404);

        return response(Storage::disk('local')->get($company->logo_path), 200, [
            'Content-Type' => $company->logo_mime ?: 'image/png',
            'Cache-Control' => 'public, max-age=86400',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function favicon(): HttpResponse
    {
        $company = CompanySetting::current();
        $path = ($company->favicon_path && Storage::disk('local')->exists($company->favicon_path))
            ? $company->favicon_path
            : $company->logo_path;
        $mime = ($company->favicon_path && Storage::disk('local')->exists($company->favicon_path))
            ? ($company->favicon_mime ?: 'image/png')
            : ($company->logo_mime ?: 'image/png');

        abort_unless($path && Storage::disk('local')->exists($path), 404);

        return response(Storage::disk('local')->get($path), 200, [
            'Content-Type' => $mime,
            'Cache-Control' => 'public, max-age=86400',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        abort_unless(
            $request->user()->hasRole(UserRole::SUPER_ADMIN, UserRole::HR),
            403,
            'Hanya Super Admin atau HR yang dapat mengubah profil perusahaan.',
        );

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:180'],
            'tagline' => ['nullable', 'string', 'max:200'],
            'address' => ['nullable', 'string', 'max:1000'],
            'city' => ['nullable', 'string', 'max:100'],
            'province' => ['nullable', 'string', 'max:100'],
            'postal_code' => ['nullable', 'string', 'max:15'],
            'phone' => ['nullable', 'string', 'max:50'],
            'email' => ['nullable', 'email', 'max:150'],
            'website' => ['nullable', 'string', 'max:180'],
            'npwp' => ['nullable', 'string', 'max:40'],
            'signatory_name' => ['nullable', 'string', 'max:150'],
            'signatory_title' => ['nullable', 'string', 'max:120'],
            'footer_note' => ['nullable', 'string', 'max:300'],
            'logo' => ['nullable', 'image', 'mimes:png,jpg,jpeg,webp', 'max:2048'],
            'favicon' => ['nullable', 'file', 'mimes:png,ico,jpg,jpeg,webp', 'max:1024'],
            'remove_logo' => ['boolean'],
            'remove_favicon' => ['boolean'],
        ]);

        $company = CompanySetting::firstOrNew(['id' => 1]);
        $oldValues = $company->exists ? $company->only(['name', 'address', 'city', 'phone', 'email', 'npwp']) : null;

        $company->fill([
            'name' => $validated['name'],
            'tagline' => $validated['tagline'] ?? null,
            'address' => $validated['address'] ?? null,
            'city' => $validated['city'] ?? null,
            'province' => $validated['province'] ?? null,
            'postal_code' => $validated['postal_code'] ?? null,
            'phone' => $validated['phone'] ?? null,
            'email' => $validated['email'] ?? null,
            'website' => $validated['website'] ?? null,
            'npwp' => $validated['npwp'] ?? null,
            'signatory_name' => $validated['signatory_name'] ?? null,
            'signatory_title' => $validated['signatory_title'] ?? null,
            'footer_note' => $validated['footer_note'] ?? null,
        ]);

        if (! empty($validated['remove_logo']) && $company->logo_path) {
            Storage::disk('local')->delete($company->logo_path);
            $company->logo_path = null;
            $company->logo_mime = null;
        }

        if ($request->hasFile('logo')) {
            if ($company->logo_path) {
                Storage::disk('local')->delete($company->logo_path);
            }
            $file = $request->file('logo');
            $ext = strtolower($file->getClientOriginalExtension()) ?: 'png';
            $path = 'company-branding/logo-'.Str::random(12).'.'.$ext;
            Storage::disk('local')->put($path, file_get_contents($file->getRealPath()));
            $company->logo_path = $path;
            $company->logo_mime = $file->getMimeType() ?: 'image/png';
        }

        if (! empty($validated['remove_favicon']) && $company->favicon_path) {
            Storage::disk('local')->delete($company->favicon_path);
            $company->favicon_path = null;
            $company->favicon_mime = null;
        }

        if ($request->hasFile('favicon')) {
            if ($company->favicon_path) {
                Storage::disk('local')->delete($company->favicon_path);
            }
            $file = $request->file('favicon');
            $ext = strtolower($file->getClientOriginalExtension()) ?: 'png';
            $path = 'company-branding/favicon-'.Str::random(12).'.'.$ext;
            Storage::disk('local')->put($path, file_get_contents($file->getRealPath()));
            $company->favicon_path = $path;
            $company->favicon_mime = $ext === 'ico' ? 'image/x-icon' : ($file->getMimeType() ?: 'image/png');
        }

        $company->save();

        AuditLogger::log(
            'company_settings_updated',
            $company,
            $oldValues,
            $company->only(['name', 'address', 'city', 'phone', 'email', 'npwp']),
            "Memperbarui profil & identitas perusahaan ({$company->name})",
            actor: $request->user(),
        );

        return back()->with('success', 'Profil, logo, dan kop surat perusahaan berhasil disimpan.');
    }

    /**
     * Contoh surat cetak resmi (Surat Keterangan Kerja PDF) yang memakai kop surat perusahaan otomatis.
     */
    public function employmentCertificatePdf(Request $request, Employee $employee): HttpResponse
    {
        $user = $request->user();
        $isOwner = $user->employee_id !== null && (int) $user->employee_id === (int) $employee->id;
        $canIssue = $user->hasRole(UserRole::SUPER_ADMIN, UserRole::HR);

        abort_unless($isOwner || $canIssue, 403, 'Anda tidak memiliki akses untuk mencetak surat karyawan ini.');

        $employee->load(['department', 'position', 'activePlacement.office', 'activePlacement.region', 'activePlacement.site']);
        $company = CompanySetting::current();

        $pdf = Pdf::loadView('pdf.employment-certificate', [
            'company' => $company,
            'employee' => $employee,
            'letterNumber' => sprintf('HR/%s/%s/%04d', now('Asia/Jakarta')->format('m'), now('Asia/Jakarta')->format('Y'), $employee->id),
        ])->setPaper('a4');

        AuditLogger::log(
            'employment_certificate_printed',
            $employee,
            null,
            ['employee_number' => $employee->employee_number],
            "Mencetak Surat Keterangan Kerja {$employee->employee_number}",
            actor: $user,
        );

        return $pdf->download("surat-keterangan-kerja-{$employee->employee_number}.pdf");
    }
}
