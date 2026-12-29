<?php

namespace App\Http\Controllers;

use App\Enums\UserRole;
use App\Models\Employee;
use App\Models\Region;
use App\Models\Site;
use App\Models\SupervisorScope;
use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Inertia\Inertia;
use Inertia\Response;

class UserController extends Controller
{
    public function index(Request $request): Response
    {
        abort_unless($request->user()->role->canManageUsers(), 403);

        $users = User::query()
            ->with([
                'employee:id,employee_number,full_name',
                'supervisorScopes.region:id,code,name',
                'supervisorScopes.site:id,code,name',
            ])
            ->when($request->string('search')->toString(), function ($q, $search) {
                $q->where(function ($sub) use ($search) {
                    $sub->where('name', 'ilike', "%{$search}%")
                        ->orWhere('email', 'ilike', "%{$search}%");
                });
            })
            ->when($request->string('role')->toString(), fn ($q, $role) => $q->where('role', $role))
            ->orderBy('name')
            ->paginate(15)
            ->withQueryString()
            ->through(fn (User $u) => [
                'id' => $u->id,
                'name' => $u->name,
                'email' => $u->email,
                'role' => $u->role->value,
                'role_label' => $u->role->label(),
                'is_active' => $u->is_active,
                'must_change_password' => $u->must_change_password,
                'last_login_at' => $u->last_login_at?->format('d/m/Y H:i'),
                'employee' => $u->employee ? [
                    'id' => $u->employee->id,
                    'employee_number' => $u->employee->employee_number,
                    'full_name' => $u->employee->full_name,
                ] : null,
                'region_ids' => $u->supervisorScopes->whereNotNull('region_id')->pluck('region_id')->values()->all(),
                'site_ids' => $u->supervisorScopes->whereNotNull('site_id')->pluck('site_id')->values()->all(),
                'scope_labels' => $u->supervisorScopes->map(function ($s) {
                    if ($s->region) {
                        return 'Wilayah: '.$s->region->name;
                    }

                    return $s->site ? 'Site: '.$s->site->name : null;
                })->filter()->values()->all(),
            ]);

        return Inertia::render('Users/Index', [
            'users' => $users,
            'filters' => [
                'search' => $request->string('search')->toString(),
                'role' => $request->string('role')->toString(),
            ],
            'options' => [
                'roles' => UserRole::options(),
                'regions' => Region::orderBy('name')->get(['id', 'code', 'name']),
                'sites' => Site::with('region:id,name')->orderBy('name')->get(['id', 'region_id', 'code', 'name']),
                'employees' => Employee::orderBy('full_name')->get(['id', 'employee_number', 'full_name']),
            ],
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        abort_unless($request->user()->role->canManageUsers(), 403);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'email' => ['required', 'email', 'max:150', Rule::unique('users', 'email')],
            'password' => ['required', Password::min(8)->mixedCase()->numbers()],
            'role' => ['required', Rule::in(UserRole::values())],
            'employee_id' => ['nullable', 'exists:employees,id', Rule::unique('users', 'employee_id')],
            'is_active' => ['boolean'],
            'must_change_password' => ['boolean'],
            'region_ids' => ['array'],
            'region_ids.*' => ['exists:regions,id'],
            'site_ids' => ['array'],
            'site_ids.*' => ['exists:sites,id'],
            'use_custom_permissions' => ['boolean'],
            'custom_modules' => ['array'],
            'custom_modules.*' => ['string', Rule::in(\App\Enums\AppModule::values())],
        ]);

        $actor = $request->user();

        DB::transaction(function () use ($validated, $actor) {
            $user = User::create([
                'name' => $validated['name'],
                'email' => strtolower(trim($validated['email'])),
                'password' => Hash::make($validated['password']),
                'role' => $validated['role'],
                'employee_id' => $validated['employee_id'] ?? null,
                'is_active' => $validated['is_active'] ?? true,
                'must_change_password' => $validated['must_change_password'] ?? true,
            ]);

            if ($user->hasRole(UserRole::SUPERVISOR)) {
                $this->syncSupervisorScopes($user, $validated['region_ids'] ?? [], $validated['site_ids'] ?? []);
            }

            if (array_key_exists('use_custom_permissions', $validated)) {
                app(\App\Services\PermissionService::class)->syncUserModules(
                    $user,
                    (bool) $validated['use_custom_permissions'],
                    $validated['custom_modules'] ?? [],
                    $actor,
                );
            }

            AuditLogger::log(
                action: 'created',
                auditable: $user,
                newValues: [
                    'name' => $user->name,
                    'email' => $user->email,
                    'role' => $user->role->value,
                    'employee_id' => $user->employee_id,
                    'is_active' => $user->is_active,
                    'region_ids' => $validated['region_ids'] ?? [],
                    'site_ids' => $validated['site_ids'] ?? [],
                ],
                description: "Membuat akun user {$user->email} dengan role {$user->role->label()}",
                actor: $actor,
            );
        });

        return back()->with('success', 'Akun pengguna berhasil ditambahkan.');
    }

    public function update(Request $request, User $user): RedirectResponse
    {
        abort_unless($request->user()->role->canManageUsers(), 403);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'email' => ['required', 'email', 'max:150', Rule::unique('users', 'email')->ignore($user->id)],
            'password' => ['nullable', Password::min(8)->mixedCase()->numbers()],
            'role' => ['required', Rule::in(UserRole::values())],
            'employee_id' => ['nullable', 'exists:employees,id', Rule::unique('users', 'employee_id')->ignore($user->id)],
            'is_active' => ['boolean'],
            'must_change_password' => ['boolean'],
            'region_ids' => ['array'],
            'region_ids.*' => ['exists:regions,id'],
            'site_ids' => ['array'],
            'site_ids.*' => ['exists:sites,id'],
            'use_custom_permissions' => ['boolean'],
            'custom_modules' => ['array'],
            'custom_modules.*' => ['string', Rule::in(\App\Enums\AppModule::values())],
        ]);

        $actor = $request->user();

        if ((int) $user->id === (int) $actor->id && isset($validated['is_active']) && ! $validated['is_active']) {
            return back()->with('error', 'Anda tidak dapat menonaktifkan akun Anda sendiri.');
        }

        DB::transaction(function () use ($user, $validated, $actor) {
            $oldRole = $user->role->value;
            $oldValues = [
                'name' => $user->name,
                'email' => $user->email,
                'role' => $oldRole,
                'employee_id' => $user->employee_id,
                'is_active' => $user->is_active,
                'region_ids' => $user->managedRegionIds(),
                'site_ids' => $user->supervisorScopes()->whereNotNull('site_id')->pluck('site_id')->map(fn ($id) => (int) $id)->all(),
            ];

            $payload = [
                'name' => $validated['name'],
                'email' => strtolower(trim($validated['email'])),
                'role' => $validated['role'],
                'employee_id' => $validated['employee_id'] ?? null,
                'is_active' => $validated['is_active'] ?? $user->is_active,
                'must_change_password' => $validated['must_change_password'] ?? $user->must_change_password,
            ];

            if (! empty($validated['password'])) {
                $payload['password'] = Hash::make($validated['password']);
                $payload['must_change_password'] = true;
            }

            $user->update($payload);

            if ($user->hasRole(UserRole::SUPERVISOR)) {
                $this->syncSupervisorScopes($user, $validated['region_ids'] ?? [], $validated['site_ids'] ?? []);
            } else {
                $user->supervisorScopes()->delete();
            }

            if (array_key_exists('use_custom_permissions', $validated)) {
                app(\App\Services\PermissionService::class)->syncUserModules(
                    $user,
                    (bool) $validated['use_custom_permissions'],
                    $validated['custom_modules'] ?? [],
                    $actor,
                );
            }

            $action = $oldRole !== $user->role->value ? 'role_changed' : 'updated';

            AuditLogger::log(
                action: $action,
                auditable: $user,
                oldValues: $oldValues,
                newValues: [
                    'name' => $user->name,
                    'email' => $user->email,
                    'role' => $user->role->value,
                    'employee_id' => $user->employee_id,
                    'is_active' => $user->is_active,
                    'region_ids' => $user->hasRole(UserRole::SUPERVISOR) ? ($validated['region_ids'] ?? []) : [],
                    'site_ids' => $user->hasRole(UserRole::SUPERVISOR) ? ($validated['site_ids'] ?? []) : [],
                    'password_reset' => ! empty($validated['password']),
                ],
                description: $action === 'role_changed'
                    ? "Mengubah role {$user->email} dari {$oldRole} ke {$user->role->value}"
                    : "Memperbarui akun user {$user->email}",
                actor: $actor,
            );
        });

        return back()->with('success', "Akun {$user->email} berhasil diperbarui.");
    }

    /**
     * @param  array<int|string>  $regionIds
     * @param  array<int|string>  $siteIds
     */
    private function syncSupervisorScopes(User $user, array $regionIds, array $siteIds): void
    {
        $user->supervisorScopes()->delete();

        foreach (array_unique(array_map('intval', $regionIds)) as $regionId) {
            SupervisorScope::create([
                'user_id' => $user->id,
                'region_id' => $regionId,
                'site_id' => null,
            ]);
        }

        foreach (array_unique(array_map('intval', $siteIds)) as $siteId) {
            SupervisorScope::create([
                'user_id' => $user->id,
                'region_id' => null,
                'site_id' => $siteId,
            ]);
        }
    }
}
