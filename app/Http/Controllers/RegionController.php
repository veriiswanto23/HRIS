<?php

namespace App\Http\Controllers;

use App\Enums\UserRole;
use App\Models\Office;
use App\Models\Region;
use App\Services\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class RegionController extends Controller
{
    public function index(Request $request): Response
    {
        $user = $request->user();
        abort_unless(! $user->hasRole(UserRole::KARYAWAN), 403);

        $query = Region::query()
            ->with('office:id,code,name')
            ->withCount(['sites', 'activePlacements']);

        if ($user->hasRole(UserRole::SUPERVISOR)) {
            $regionIds = $user->managedRegionIds();
            $siteIds = $user->managedSiteIds();

            $query->where(function ($q) use ($regionIds, $siteIds) {
                if (! empty($regionIds)) {
                    $q->orWhereIn('id', $regionIds);
                }
                if (! empty($siteIds)) {
                    $q->orWhereHas('sites', fn ($sq) => $sq->whereIn('id', $siteIds));
                }
                if (empty($regionIds) && empty($siteIds)) {
                    $q->whereRaw('1 = 0');
                }
            });
        }

        $regions = $query
            ->when($request->integer('office_id'), fn ($q, $officeId) => $q->where('office_id', $officeId))
            ->when($request->string('search')->toString(), function ($q, $search) {
                $q->where(function ($sub) use ($search) {
                    $sub->where('name', 'ilike', "%{$search}%")
                        ->orWhere('code', 'ilike', "%{$search}%");
                });
            })
            ->orderBy('name')
            ->paginate(15)
            ->withQueryString();

        return Inertia::render('Organization/Regions', [
            'regions' => $regions,
            'offices' => Office::orderBy('name')->get(['id', 'code', 'name', 'is_active']),
            'filters' => [
                'search' => $request->string('search')->toString(),
                'office_id' => $request->integer('office_id') ?: null,
            ],
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        abort_unless($request->user()->role->canManageOrganization(), 403);

        $validated = $request->validate([
            'office_id' => ['required', 'exists:offices,id'],
            'code' => ['required', 'string', 'max:30', Rule::unique('regions', 'code')->whereNull('deleted_at')],
            'name' => ['required', 'string', 'max:150'],
            'description' => ['nullable', 'string', 'max:1000'],
            'is_active' => ['boolean'],
        ], [
            'office_id.required' => 'Kantor induk wajib dipilih.',
            'code.required' => 'Kode wilayah wajib diisi.',
            'code.unique' => 'Kode wilayah sudah digunakan.',
            'name.required' => 'Nama wilayah wajib diisi.',
        ]);

        $region = Region::create([
            ...$validated,
            'code' => strtoupper(trim($validated['code'])),
            'is_active' => $validated['is_active'] ?? true,
        ]);

        AuditLogger::log('created', $region, null, $region->toArray(), "Menambahkan wilayah {$region->name}");

        return back()->with('success', "Wilayah {$region->name} berhasil ditambahkan.");
    }

    public function update(Request $request, Region $region): RedirectResponse
    {
        abort_unless($request->user()->role->canManageOrganization(), 403);

        $validated = $request->validate([
            'office_id' => ['required', 'exists:offices,id'],
            'code' => ['required', 'string', 'max:30', Rule::unique('regions', 'code')->ignore($region->id)->whereNull('deleted_at')],
            'name' => ['required', 'string', 'max:150'],
            'description' => ['nullable', 'string', 'max:1000'],
            'is_active' => ['boolean'],
        ]);

        $old = $region->only(['office_id', 'code', 'name', 'description', 'is_active']);

        $region->update([
            ...$validated,
            'code' => strtoupper(trim($validated['code'])),
        ]);

        AuditLogger::log('updated', $region, $old, $region->only(['office_id', 'code', 'name', 'description', 'is_active']), "Memperbarui wilayah {$region->name}");

        return back()->with('success', "Wilayah {$region->name} berhasil diperbarui.");
    }

    public function destroy(Request $request, Region $region): RedirectResponse
    {
        abort_unless($request->user()->role->canManageOrganization(), 403);

        if ($region->sites()->exists() || $region->activePlacements()->exists()) {
            return back()->with('error', 'Wilayah tidak dapat dinonaktifkan karena masih memiliki site atau penempatan aktif.');
        }

        $old = $region->only(['office_id', 'code', 'name', 'is_active']);
        $region->update(['is_active' => false]);
        $region->delete();

        AuditLogger::log('deleted', $region, $old, ['is_active' => false], "Menonaktifkan wilayah {$region->name}");

        return back()->with('success', "Wilayah {$region->name} berhasil dinonaktifkan.");
    }
}
