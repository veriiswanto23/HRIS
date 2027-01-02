<?php

namespace App\Http\Controllers;

use App\Enums\UserRole;
use App\Models\Region;
use App\Models\Site;
use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class SiteController extends Controller
{
    public function index(Request $request): Response
    {
        $user = $request->user();
        abort_unless(! $user->role->isFieldEmployee(), 403);

        $query = Site::query()
            ->with(['region:id,office_id,code,name', 'region.office:id,code,name', 'supervisor:id,name,email'])
            ->withCount('activePlacements');

        if ($user->role->isScopedSupervisor()) {
            $visibleSiteIds = $user->effectiveVisibleSiteIds();
            $query->whereIn('id', empty($visibleSiteIds) ? [0] : $visibleSiteIds);
        }

        $sites = $query
            ->when($request->integer('region_id'), fn ($q, $regionId) => $q->where('region_id', $regionId))
            ->when($request->string('search')->toString(), function ($q, $search) {
                $q->where(function ($sub) use ($search) {
                    $sub->where('name', 'ilike', "%{$search}%")
                        ->orWhere('code', 'ilike', "%{$search}%")
                        ->orWhere('address', 'ilike', "%{$search}%");
                });
            })
            ->orderBy('name')
            ->paginate(15)
            ->withQueryString();

        return Inertia::render('Organization/Sites', [
            'sites' => $sites,
            'regions' => Region::with('office:id,name')->orderBy('name')->get(['id', 'office_id', 'code', 'name', 'is_active']),
            'supervisors' => User::whereIn('role', [UserRole::CONTROL_ROOM->value, UserRole::COMMAND_CENTER->value])
                ->where('is_active', true)
                ->orderBy('name')
                ->get(['id', 'name', 'email']),
            'filters' => [
                'search' => $request->string('search')->toString(),
                'region_id' => $request->integer('region_id') ?: null,
            ],
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        abort_unless($request->user()->role->canManageOrganization(), 403);

        $validated = $request->validate([
            'region_id' => ['required', 'exists:regions,id'],
            'code' => ['required', 'string', 'max:30', Rule::unique('sites', 'code')->whereNull('deleted_at')],
            'name' => ['required', 'string', 'max:150'],
            'address' => ['required', 'string', 'max:1000'],
            'latitude' => ['required', 'numeric', 'between:-90,90'],
            'longitude' => ['required', 'numeric', 'between:-180,180'],
            'attendance_radius_meters' => ['required', 'integer', 'min:10', 'max:10000'],
            'schedule_type' => ['nullable', Rule::in(['non_shift', 'shift'])],
            'supervisor_user_id' => ['nullable', 'exists:users,id'],
            'is_active' => ['boolean'],
        ], [
            'region_id.required' => 'Wilayah wajib dipilih.',
            'code.unique' => 'Kode site sudah digunakan.',
            'address.required' => 'Alamat site wajib diisi.',
            'latitude.between' => 'Latitude harus di antara -90 dan 90.',
            'longitude.between' => 'Longitude harus di antara -180 dan 180.',
            'attendance_radius_meters.min' => 'Radius absensi minimal 10 meter.',
            'schedule_type.in' => 'Pola jadwal harus shift atau non_shift.',
        ]);

        $site = Site::create([
            ...$validated,
            'code' => strtoupper(trim($validated['code'])),
            'schedule_type' => $validated['schedule_type'] ?? 'non_shift',
            'is_active' => $validated['is_active'] ?? true,
        ]);

        AuditLogger::log('created', $site, null, $site->toArray(), "Menambahkan site {$site->name}");

        return back()->with('success', "Site {$site->name} berhasil ditambahkan.");
    }

    public function update(Request $request, Site $site): RedirectResponse
    {
        abort_unless($request->user()->role->canManageOrganization(), 403);

        $validated = $request->validate([
            'region_id' => ['required', 'exists:regions,id'],
            'code' => ['required', 'string', 'max:30', Rule::unique('sites', 'code')->ignore($site->id)->whereNull('deleted_at')],
            'name' => ['required', 'string', 'max:150'],
            'address' => ['required', 'string', 'max:1000'],
            'latitude' => ['required', 'numeric', 'between:-90,90'],
            'longitude' => ['required', 'numeric', 'between:-180,180'],
            'attendance_radius_meters' => ['required', 'integer', 'min:10', 'max:10000'],
            'schedule_type' => ['nullable', Rule::in(['non_shift', 'shift'])],
            'supervisor_user_id' => ['nullable', 'exists:users,id'],
            'is_active' => ['boolean'],
        ]);

        $old = $site->only([
            'region_id', 'code', 'name', 'address', 'latitude', 'longitude',
            'attendance_radius_meters', 'schedule_type', 'supervisor_user_id', 'is_active',
        ]);

        $site->update([
            ...$validated,
            'code' => strtoupper(trim($validated['code'])),
            'schedule_type' => $validated['schedule_type'] ?? $site->schedule_type ?? 'non_shift',
        ]);

        AuditLogger::log(
            'updated',
            $site,
            $old,
            $site->only(array_keys($old)),
            "Memperbarui site {$site->name}",
        );

        return back()->with('success', "Site {$site->name} berhasil diperbarui.");
    }

    public function destroy(Request $request, Site $site): RedirectResponse
    {
        abort_unless($request->user()->role->canManageOrganization(), 403);

        if ($site->activePlacements()->exists()) {
            return back()->with('error', 'Site tidak dapat dinonaktifkan karena masih memiliki karyawan aktif di lokasi ini.');
        }

        $old = $site->only(['region_id', 'code', 'name', 'is_active']);
        $site->update(['is_active' => false]);
        $site->delete();

        AuditLogger::log('deleted', $site, $old, ['is_active' => false], "Menonaktifkan site {$site->name}");

        return back()->with('success', "Site {$site->name} berhasil dinonaktifkan.");
    }
}
