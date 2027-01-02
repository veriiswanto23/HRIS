<?php

namespace App\Http\Controllers;

use App\Models\Shift;
use App\Models\Site;
use App\Services\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class ShiftController extends Controller
{
    public function index(Request $request): Response
    {
        $user = $request->user();
        abort_unless(! $user->role->isFieldEmployee(), 403);

        $siteFilter = $request->string('site_id')->toString();
        $search = trim($request->string('search')->toString());
        $statusFilter = $request->string('status')->toString();

        $query = Shift::query()
            ->with('site:id,code,name,schedule_type')
            ->withCount('rosters');

        if ($user->role->isScopedSupervisor()) {
            $visibleSiteIds = $user->effectiveVisibleSiteIds();
            $query->where(function ($q) use ($visibleSiteIds) {
                $q->whereNull('site_id');
                if (! empty($visibleSiteIds)) {
                    $q->orWhereIn('site_id', $visibleSiteIds);
                }
            });
        }

        $shifts = $query
            ->when($siteFilter === 'global', fn ($q) => $q->whereNull('site_id'))
            ->when($siteFilter !== '' && $siteFilter !== 'global' && ctype_digit($siteFilter), fn ($q) => $q->where('site_id', (int) $siteFilter))
            ->when($search !== '', function ($q) use ($search) {
                $q->where(function ($sub) use ($search) {
                    $sub->where('code', 'ilike', "%{$search}%")
                        ->orWhere('name', 'ilike', "%{$search}%");
                });
            })
            ->when($statusFilter === 'active', fn ($q) => $q->where('is_active', true))
            ->when($statusFilter === 'inactive', fn ($q) => $q->where('is_active', false))
            ->orderByRaw('site_id IS NOT NULL')
            ->orderBy('site_id')
            ->orderBy('start_time')
            ->paginate(20)
            ->withQueryString();

        $sitesQuery = Site::orderBy('name');
        if ($user->role->isScopedSupervisor()) {
            $ids = $user->effectiveVisibleSiteIds();
            $sitesQuery->whereIn('id', empty($ids) ? [0] : $ids);
        }

        return Inertia::render('Attendance/Shifts', [
            'shifts' => $shifts,
            'sites' => $sitesQuery->get(['id', 'code', 'name', 'schedule_type']),
            'filters' => [
                'site_id' => $siteFilter !== '' ? $siteFilter : null,
                'search' => $search,
                'status' => $statusFilter !== '' ? $statusFilter : null,
            ],
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        abort_unless($request->user()->role->canManageOrganization(), 403);

        $validated = $request->validate([
            'site_id' => ['nullable', 'exists:sites,id'],
            'code' => [
                'required',
                'string',
                'max:30',
                Rule::unique('shifts', 'code')
                    ->where(fn ($q) => $request->input('site_id')
                        ? $q->where('site_id', $request->input('site_id'))
                        : $q->whereNull('site_id'))
                    ->whereNull('deleted_at'),
            ],
            'name' => ['required', 'string', 'max:120'],
            'start_time' => ['required', 'date_format:H:i'],
            'end_time' => ['required', 'date_format:H:i'],
            'late_tolerance_minutes' => ['required', 'integer', 'min:0', 'max:180'],
            'is_overnight' => ['boolean'],
            'working_days' => ['required', 'array', 'min:1'],
            'working_days.*' => ['integer', 'between:1,7'],
            'is_active' => ['boolean'],
        ], [
            'code.unique' => 'Kode shift sudah digunakan pada site/cakupan tersebut.',
            'working_days.required' => 'Pilih minimal satu hari kerja.',
        ]);

        $shift = Shift::create([
            'site_id' => $validated['site_id'] ?: null,
            'code' => strtoupper(trim($validated['code'])),
            'name' => trim($validated['name']),
            'start_time' => $validated['start_time'],
            'end_time' => $validated['end_time'],
            'late_tolerance_minutes' => $validated['late_tolerance_minutes'],
            'is_overnight' => (bool) ($validated['is_overnight'] ?? false),
            'working_days' => array_values(array_unique(array_map('intval', $validated['working_days']))),
            'is_active' => (bool) ($validated['is_active'] ?? true),
        ]);

        AuditLogger::log('created', $shift, null, $shift->toArray(), "Menambahkan shift {$shift->name} ({$shift->code})");

        return back()->with('success', "Shift {$shift->name} berhasil ditambahkan.");
    }

    public function update(Request $request, Shift $shift): RedirectResponse
    {
        abort_unless($request->user()->role->canManageOrganization(), 403);

        $validated = $request->validate([
            'site_id' => ['nullable', 'exists:sites,id'],
            'code' => [
                'required',
                'string',
                'max:30',
                Rule::unique('shifts', 'code')
                    ->ignore($shift->id)
                    ->where(fn ($q) => $request->input('site_id')
                        ? $q->where('site_id', $request->input('site_id'))
                        : $q->whereNull('site_id'))
                    ->whereNull('deleted_at'),
            ],
            'name' => ['required', 'string', 'max:120'],
            'start_time' => ['required', 'date_format:H:i'],
            'end_time' => ['required', 'date_format:H:i'],
            'late_tolerance_minutes' => ['required', 'integer', 'min:0', 'max:180'],
            'is_overnight' => ['boolean'],
            'working_days' => ['required', 'array', 'min:1'],
            'working_days.*' => ['integer', 'between:1,7'],
            'is_active' => ['boolean'],
        ], [
            'code.unique' => 'Kode shift sudah digunakan pada site/cakupan tersebut.',
            'working_days.required' => 'Pilih minimal satu hari kerja.',
        ]);

        $old = $shift->only(['site_id', 'code', 'name', 'start_time', 'end_time', 'late_tolerance_minutes', 'is_overnight', 'working_days', 'is_active']);

        $shift->update([
            'site_id' => $validated['site_id'] ?: null,
            'code' => strtoupper(trim($validated['code'])),
            'name' => trim($validated['name']),
            'start_time' => $validated['start_time'],
            'end_time' => $validated['end_time'],
            'late_tolerance_minutes' => $validated['late_tolerance_minutes'],
            'is_overnight' => (bool) ($validated['is_overnight'] ?? false),
            'working_days' => array_values(array_unique(array_map('intval', $validated['working_days']))),
            'is_active' => (bool) ($validated['is_active'] ?? true),
        ]);

        AuditLogger::log('updated', $shift, $old, $shift->only(array_keys($old)), "Memperbarui shift {$shift->name}");

        return back()->with('success', "Shift {$shift->name} berhasil diperbarui.");
    }

    public function destroy(Request $request, Shift $shift): RedirectResponse
    {
        abort_unless($request->user()->role->canManageOrganization(), 403);

        if ($shift->rosters()->exists()) {
            $shift->update(['is_active' => false]);
            AuditLogger::log('updated', $shift, ['is_active' => true], ['is_active' => false], "Menonaktifkan shift {$shift->name} (memiliki riwayat roster)");

            return back()->with('success', "Shift {$shift->name} dinonaktifkan karena sudah memiliki riwayat jadwal.");
        }

        $shift->update(['is_active' => false]);
        $shift->delete();
        AuditLogger::log('deleted', $shift, ['code' => $shift->code, 'name' => $shift->name], null, "Menghapus shift {$shift->name}");

        return back()->with('success', "Shift {$shift->name} berhasil dihapus.");
    }
}
