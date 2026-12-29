<?php

namespace App\Policies;

use App\Enums\UserRole;
use App\Models\AttendanceCorrection;
use App\Models\AttendanceRecord;
use App\Models\Employee;
use App\Models\User;

class AttendancePolicy
{
    public function viewRecord(User $user, AttendanceRecord $record): bool
    {
        if ($user->role->hasGlobalVisibility()) {
            return true;
        }

        if ($user->hasRole(UserRole::SUPERVISOR)) {
            return Employee::visibleTo($user)->whereKey($record->employee_id)->exists();
        }

        return $user->employee_id !== null && (int) $user->employee_id === (int) $record->employee_id;
    }

    public function reviewRecord(User $user, AttendanceRecord $record): bool
    {
        if ($user->hasRole(UserRole::SUPER_ADMIN, UserRole::HR)) {
            return true;
        }

        if ($user->hasRole(UserRole::SUPERVISOR)) {
            return Employee::visibleTo($user)->whereKey($record->employee_id)->exists();
        }

        return false;
    }

    public function viewCorrection(User $user, AttendanceCorrection $correction): bool
    {
        if ($user->role->hasGlobalVisibility()) {
            return true;
        }

        if ($user->hasRole(UserRole::SUPERVISOR)) {
            return Employee::visibleTo($user)->whereKey($correction->employee_id)->exists();
        }

        return $user->employee_id !== null && (int) $user->employee_id === (int) $correction->employee_id;
    }

    public function reviewCorrection(User $user, AttendanceCorrection $correction): bool
    {
        if ($user->hasRole(UserRole::SUPER_ADMIN, UserRole::HR)) {
            return true;
        }

        if ($user->hasRole(UserRole::SUPERVISOR)) {
            // Supervisor tidak boleh menyetujui koreksinya sendiri
            if ($user->employee_id && (int) $user->employee_id === (int) $correction->employee_id) {
                return false;
            }

            return Employee::visibleTo($user)->whereKey($correction->employee_id)->exists();
        }

        return false;
    }
}
