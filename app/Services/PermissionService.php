<?php

namespace App\Services;

use App\Enums\AppModule;
use App\Enums\UserRole;
use App\Models\RoleModulePermission;
use App\Models\User;
use App\Models\UserModulePermission;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class PermissionService
{
    /**
     * Daftar modul yang diizinkan untuk suatu role.
     * Jika tabel belum terisi untuk role tersebut, kembalikan default bawaan.
     *
     * @return array<string>
     */
    public function getRoleModules(UserRole $role): array
    {
        if ($role === UserRole::SUPER_ADMIN) {
            return AppModule::values();
        }

        if (! Schema::hasTable('role_module_permissions')) {
            return AppModule::defaultsForRole($role);
        }

        $rows = RoleModulePermission::where('role', $role->value)->get(['module', 'is_allowed']);

        if ($rows->isEmpty()) {
            return AppModule::defaultsForRole($role);
        }

        $valid = array_flip(AppModule::values());

        return $rows
            ->where('is_allowed', true)
            ->pluck('module')
            ->filter(fn ($m) => isset($valid[$m]))
            ->values()
            ->all();
    }

    /**
     * Daftar modul efektif milik satu pengguna (memperhitungkan override per-user).
     *
     * @return array<string>
     */
    public function getEffectiveModules(User $user): array
    {
        if ($user->hasRole(UserRole::SUPER_ADMIN)) {
            return AppModule::values();
        }

        if ($user->use_custom_permissions && Schema::hasTable('user_module_permissions')) {
            $valid = array_flip(AppModule::values());

            return UserModulePermission::where('user_id', $user->id)
                ->pluck('module')
                ->filter(fn ($m) => isset($valid[$m]))
                ->values()
                ->all();
        }

        return $this->getRoleModules($user->role);
    }

    public function canAccess(User $user, string $module): bool
    {
        if ($user->hasRole(UserRole::SUPER_ADMIN)) {
            return true;
        }

        return in_array($module, $this->getEffectiveModules($user), true);
    }

    /**
     * Menyimpan konfigurasi modul untuk satu role (menyimpan true/false untuk seluruh modul
     * agar pencabutan semua modul tidak jatuh kembali ke nilai default).
     *
     * @param  array<string>  $allowedModules
     */
    public function syncRoleModules(UserRole $role, array $allowedModules, User $actor): void
    {
        if ($role === UserRole::SUPER_ADMIN) {
            return; // Super Admin selalu memiliki seluruh akses agar tidak terkunci
        }

        $allowedSet = array_flip(array_values(array_intersect($allowedModules, AppModule::values())));
        $oldModules = $this->getRoleModules($role);

        DB::transaction(function () use ($role, $allowedSet) {
            foreach (AppModule::values() as $module) {
                RoleModulePermission::updateOrCreate(
                    ['role' => $role->value, 'module' => $module],
                    ['is_allowed' => isset($allowedSet[$module])],
                );
            }
        });

        AuditLogger::log(
            action: 'role_permissions_updated',
            auditable: 'RolePermission',
            oldValues: ['role' => $role->value, 'modules' => $oldModules],
            newValues: ['role' => $role->value, 'modules' => array_keys($allowedSet)],
            description: "Memperbarui permission modul untuk role {$role->label()} (".count($allowedSet).' modul aktif)',
            actor: $actor,
        );
    }

    /**
     * Menyimpan override permission modul per pengguna.
     *
     * @param  array<string>  $allowedModules
     */
    public function syncUserModules(User $user, bool $useCustom, array $allowedModules, User $actor): void
    {
        if ($user->hasRole(UserRole::SUPER_ADMIN)) {
            $user->update(['use_custom_permissions' => false]);
            UserModulePermission::where('user_id', $user->id)->delete();

            return;
        }

        $clean = array_values(array_unique(array_intersect($allowedModules, AppModule::values())));

        DB::transaction(function () use ($user, $useCustom, $clean) {
            $user->update(['use_custom_permissions' => $useCustom]);
            UserModulePermission::where('user_id', $user->id)->delete();

            if ($useCustom) {
                foreach ($clean as $module) {
                    UserModulePermission::create([
                        'user_id' => $user->id,
                        'module' => $module,
                    ]);
                }
            }
        });

        AuditLogger::log(
            action: 'user_permissions_updated',
            auditable: $user,
            newValues: [
                'use_custom_permissions' => $useCustom,
                'modules' => $useCustom ? $clean : [],
            ],
            description: $useCustom
                ? "Mengatur permission khusus untuk {$user->email} (".count($clean).' modul)'
                : "Mengembalikan permission {$user->email} mengikuti default role {$user->role->label()}",
            actor: $actor,
        );
    }

    /**
     * Memastikan seluruh role memiliki baris default pada database.
     */
    public function seedDefaults(): void
    {
        foreach (UserRole::cases() as $role) {
            $defaults = array_flip(AppModule::defaultsForRole($role));
            foreach (AppModule::values() as $module) {
                RoleModulePermission::firstOrCreate(
                    ['role' => $role->value, 'module' => $module],
                    ['is_allowed' => isset($defaults[$module])],
                );
            }
        }
    }
}
