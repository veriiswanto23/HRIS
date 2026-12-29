<?php

namespace App\Http\Controllers;

use App\Models\Department;
use App\Models\Position;
use App\Services\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class PositionController extends Controller
{
    public function index(Request $request): Response
    {
        abort_unless(! $request->user()->role->isFieldEmployee(), 403);

        $positions = Position::query()
            ->with('department:id,code,name')
            ->withCount('employees')
            ->when($request->integer('department_id'), fn ($q, $deptId) => $q->where('department_id', $deptId))
            ->when($request->string('search')->toString(), function ($q, $search) {
                $q->where(function ($sub) use ($search) {
                    $sub->where('name', 'ilike', "%{$search}%")
                        ->orWhere('code', 'ilike', "%{$search}%");
                });
            })
            ->orderBy('level')
            ->orderBy('name')
            ->paginate(15)
            ->withQueryString();

        return Inertia::render('Organization/Positions', [
            'positions' => $positions,
            'departments' => Department::orderBy('name')->get(['id', 'code', 'name', 'is_active']),
            'filters' => [
                'search' => $request->string('search')->toString(),
                'department_id' => $request->integer('department_id') ?: null,
            ],
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        abort_unless($request->user()->role->canManageOrganization(), 403);

        $validated = $request->validate([
            'department_id' => ['nullable', 'exists:departments,id'],
            'code' => ['required', 'string', 'max:30', Rule::unique('positions', 'code')->whereNull('deleted_at')],
            'name' => ['required', 'string', 'max:150'],
            'level' => ['required', 'integer', 'min:1', 'max:20'],
            'is_active' => ['boolean'],
        ]);

        $position = Position::create([
            ...$validated,
            'code' => strtoupper(trim($validated['code'])),
            'is_active' => $validated['is_active'] ?? true,
        ]);

        AuditLogger::log('created', $position, null, $position->toArray(), "Menambahkan jabatan {$position->name}");

        return back()->with('success', "Jabatan {$position->name} berhasil ditambahkan.");
    }

    public function update(Request $request, Position $position): RedirectResponse
    {
        abort_unless($request->user()->role->canManageOrganization(), 403);

        $validated = $request->validate([
            'department_id' => ['nullable', 'exists:departments,id'],
            'code' => ['required', 'string', 'max:30', Rule::unique('positions', 'code')->ignore($position->id)->whereNull('deleted_at')],
            'name' => ['required', 'string', 'max:150'],
            'level' => ['required', 'integer', 'min:1', 'max:20'],
            'is_active' => ['boolean'],
        ]);

        $old = $position->only(['department_id', 'code', 'name', 'level', 'is_active']);

        $position->update([
            ...$validated,
            'code' => strtoupper(trim($validated['code'])),
        ]);

        AuditLogger::log('updated', $position, $old, $position->only(array_keys($old)), "Memperbarui jabatan {$position->name}");

        return back()->with('success', "Jabatan {$position->name} berhasil diperbarui.");
    }

    public function destroy(Request $request, Position $position): RedirectResponse
    {
        abort_unless($request->user()->role->canManageOrganization(), 403);

        if ($position->employees()->exists()) {
            return back()->with('error', 'Jabatan tidak dapat dinonaktifkan karena masih digunakan oleh data karyawan.');
        }

        $old = $position->only(['department_id', 'code', 'name', 'level', 'is_active']);
        $position->update(['is_active' => false]);
        $position->delete();

        AuditLogger::log('deleted', $position, $old, ['is_active' => false], "Menonaktifkan jabatan {$position->name}");

        return back()->with('success', "Jabatan {$position->name} berhasil dinonaktifkan.");
    }
}
