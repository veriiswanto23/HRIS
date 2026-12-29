<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\User;
use App\Support\SensitiveData;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class AuditLogger
{
    public static function log(
        string $action,
        Model|string $auditable,
        ?array $oldValues = null,
        ?array $newValues = null,
        ?string $description = null,
        ?User $actor = null,
        ?Request $request = null,
    ): AuditLog {
        $user = $actor ?? Auth::user();
        $req = $request ?? (app()->runningInConsole() ? null : request());

        if ($auditable instanceof Model) {
            $auditableType = class_basename($auditable);
            $auditableId = $auditable->getKey();
        } else {
            $auditableType = $auditable;
            $auditableId = null;
        }

        return AuditLog::create([
            'user_id' => $user?->id,
            'user_role' => $user?->role?->value ?? (is_string($user?->role) ? $user->role : null),
            'action' => $action,
            'auditable_type' => $auditableType,
            'auditable_id' => $auditableId,
            'description' => $description,
            'old_values' => SensitiveData::sanitizeForAudit($oldValues),
            'new_values' => SensitiveData::sanitizeForAudit($newValues),
            'ip_address' => $req?->ip(),
            'user_agent' => $req?->userAgent() ? mb_substr((string) $req->userAgent(), 0, 500) : null,
        ]);
    }
}
