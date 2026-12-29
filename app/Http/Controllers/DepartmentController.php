<?php

namespace App\Http\Controllers;

use App\Models\Department;
use App\Services\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class DepartmentController extends Controller
{
    public function index(Request $request): Response
    {
        abort_unless(! $request->user()->role->isFieldEmployee(), 403);

        $departments = Department::query()
            ->withCount(['positions', 'employees'])
            ->when($request->string('search')->toString(), function ($q, $search) {
                $q->where(function ($sub) use ($search) {
                    $sub->where('name', 'ilike', "%{$search}%")
                        ->orWhere('code', 'ilike', "%{$search}%");
                });
            })
            ->orderBy('name')
            ->paginate(15)
            ->withQueryString();

        return Inertia::render('Organization/Departments', [
            'departments' => $departments,
            'filters' => [
                'search' => $request->string('search')->toString(),
            ],
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        abort_unless($request->user()->role->canManageOrganization(), 403);

        $validated = $request->validate([
            'code' => ['required', 'string', 'max:30', Rule::unique('departments', 'code')->whereNull('deleted_at')],
            'name' => ['required', 'string', 'max:150'],
            'description' => ['nullable', 'string', 'max:1000'],
            'is_active' => ['boolean'],
        ]);

        $department = Department::create([
            ...$validated,
            'code' => strtoupper(trim($validated['code'])),
            'is_active' => $validated['is_active'] ?? true,
        ]);

        AuditLogger::log('created', $department, null, $department->toArray(), "Menambahkan departemen {$department->name}");

        return back()->with('success', "Departemen {$department->name} berhasil ditambahkan.");
    }

    public function update(Request $request, Department $department): RedirectResponse
    {
        abort_unless($request->user()->role->canManageOrganization(), 403);

        $validated = $request->validate([
            'code' => ['required', 'string', 'max:30', Rule::unique('departments', 'code')->ignore($department->id)->whereNull('deleted_at')],
            'name' => ['required', 'string', 'max:150'],
            'description' => ['nullable', 'string', 'max:1000'],
            'is_active' => ['boolean'],
        ]);

        $old = $department->only(['code', 'name', 'description', 'is_active']);

        $department->update([
            ...$validated,
            'code' => strtoupper(trim($validated['code'])),
        ]);

        AuditLogger::log('updated', $department, $old, $department->only(array_keys($old)), "Memperbarui departemen {$department->name}");

        return back()->with('success', "Departemen {$department->name} berhasil diperbarui.");
    }

    public function destroy(Request $request, Department $department): RedirectResponse
    {
        abort_unless($request->user()->role->canManageOrganization(), 403);

        if ($department->employees()->exists()) {
            return back()->with('error', 'Departemen tidak dapat dinonaktifkan karena masih digunakan oleh data karyawan.');
        }

        $old = $department->only(['code', 'name', 'is_active']);
        $department->update(['is_active' => false]);
        $department->delete();

        AuditLogger::log('deleted', $department, $old, ['is_active' => false], "Menonaktifkan departemen {$department->name}");

        return back()->with('success', "Departemen {$department->name} berhasil dinonaktifkan.");
    }
}
