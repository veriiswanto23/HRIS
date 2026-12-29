<?php

namespace App\Http\Controllers;

use App\Models\Office;
use App\Services\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class OfficeController extends Controller
{
    public function index(Request $request): Response
    {
        abort_unless(! $request->user()->role->isFieldEmployee(), 403);

        $offices = Office::query()
            ->withCount(['regions', 'activePlacements'])
            ->when($request->string('search')->toString(), function ($query, $search) {
                $query->where(function ($q) use ($search) {
                    $q->where('name', 'ilike', "%{$search}%")
                        ->orWhere('code', 'ilike', "%{$search}%");
                });
            })
            ->orderBy('name')
            ->paginate(15)
            ->withQueryString();

        return Inertia::render('Organization/Offices', [
            'offices' => $offices,
            'filters' => [
                'search' => $request->string('search')->toString(),
            ],
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        abort_unless($request->user()->role->canManageOrganization(), 403);

        $validated = $request->validate([
            'code' => ['required', 'string', 'max:30', Rule::unique('offices', 'code')->whereNull('deleted_at')],
            'name' => ['required', 'string', 'max:150'],
            'address' => ['nullable', 'string', 'max:1000'],
            'phone' => ['nullable', 'string', 'max:40'],
            'is_active' => ['boolean'],
        ], [
            'code.required' => 'Kode kantor wajib diisi.',
            'code.unique' => 'Kode kantor sudah digunakan.',
            'name.required' => 'Nama kantor wajib diisi.',
        ]);

        $office = Office::create([
            ...$validated,
            'code' => strtoupper(trim($validated['code'])),
            'is_active' => $validated['is_active'] ?? true,
        ]);

        AuditLogger::log('created', $office, null, $office->toArray(), "Menambahkan kantor {$office->name}");

        return back()->with('success', "Kantor {$office->name} berhasil ditambahkan.");
    }

    public function update(Request $request, Office $office): RedirectResponse
    {
        abort_unless($request->user()->role->canManageOrganization(), 403);

        $validated = $request->validate([
            'code' => ['required', 'string', 'max:30', Rule::unique('offices', 'code')->ignore($office->id)->whereNull('deleted_at')],
            'name' => ['required', 'string', 'max:150'],
            'address' => ['nullable', 'string', 'max:1000'],
            'phone' => ['nullable', 'string', 'max:40'],
            'is_active' => ['boolean'],
        ]);

        $old = $office->only(['code', 'name', 'address', 'phone', 'is_active']);

        $office->update([
            ...$validated,
            'code' => strtoupper(trim($validated['code'])),
        ]);

        AuditLogger::log('updated', $office, $old, $office->only(['code', 'name', 'address', 'phone', 'is_active']), "Memperbarui kantor {$office->name}");

        return back()->with('success', "Kantor {$office->name} berhasil diperbarui.");
    }

    public function destroy(Request $request, Office $office): RedirectResponse
    {
        abort_unless($request->user()->role->canManageOrganization(), 403);

        if ($office->regions()->exists() || $office->activePlacements()->exists()) {
            return back()->with('error', 'Kantor tidak dapat dinonaktifkan karena masih memiliki wilayah atau penempatan aktif.');
        }

        $old = $office->only(['code', 'name', 'is_active']);
        $office->update(['is_active' => false]);
        $office->delete();

        AuditLogger::log('deleted', $office, $old, ['is_active' => false], "Menonaktifkan kantor {$office->name}");

        return back()->with('success', "Kantor {$office->name} berhasil dinonaktifkan.");
    }
}
