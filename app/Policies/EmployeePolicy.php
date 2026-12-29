<?php

namespace App\Policies;

use App\Enums\UserRole;
use App\Models\Employee;
use App\Models\User;

class EmployeePolicy
{
    public function viewAny(User $user): bool
    {
        return in_array($user->role, [
            UserRole::SUPER_ADMIN,
            UserRole::HR,
            UserRole::FINANCE,
            UserRole::CONTROL_ROOM,
            UserRole::COMMAND_CENTER,
        ], true);
    }

    public function view(User $user, Employee $employee): bool
    {
        if ($user->role->hasGlobalVisibility()) {
            return true;
        }

        if ($user->role->isScopedSupervisor()) {
            return Employee::query()
                ->withTrashed()
                ->visibleTo($user)
                ->whereKey($employee->id)
                ->exists();
        }

        return $user->employee_id !== null && (int) $user->employee_id === (int) $employee->id;
    }

    public function create(User $user): bool
    {
        return $user->role->canManageEmployees();
    }

    public function update(User $user, Employee $employee): bool
    {
        return $user->role->canManageEmployees();
    }

    public function delete(User $user, Employee $employee): bool
    {
        return $user->role->canManageEmployees();
    }

    public function mutate(User $user, Employee $employee): bool
    {
        return $user->role->canManageEmployees();
    }

    public function viewSensitive(User $user, Employee $employee): bool
    {
        return $user->role->canViewSensitiveData();
    }
}
