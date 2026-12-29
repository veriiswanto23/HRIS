<?php

namespace App\Http\Middleware;

use Illuminate\Http\Request;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    protected $rootView = 'app';

    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    public function share(Request $request): array
    {
        $user = $request->user();

        return [
            ...parent::share($request),
            'auth' => [
                'user' => $user ? [
                    'id' => $user->id,
                    'name' => $user->name,
                    'email' => $user->email,
                    'role' => $user->role->value,
                    'role_label' => $user->role->label(),
                    'employee_id' => $user->employee_id,
                    'must_change_password' => $user->must_change_password,
                    'permissions' => [
                        'can_manage_organization' => $user->role->canManageOrganization(),
                        'can_manage_employees' => $user->role->canManageEmployees(),
                        'can_view_sensitive_data' => $user->role->canViewSensitiveData(),
                        'can_view_audit_logs' => $user->canAccessModule('audit_logs'),
                        'can_manage_users' => $user->role->canManageUsers(),
                        'has_global_visibility' => $user->role->hasGlobalVisibility(),
                    ],
                    'allowed_modules' => $user->allowedModules(),
                    'unread_notifications_count' => \App\Models\AppNotification::where('user_id', $user->id)->whereNull('read_at')->count(),
                ] : null,
            ],
            'flash' => [
                'success' => fn () => $request->session()->get('success'),
                'error' => fn () => $request->session()->get('error'),
                'warning' => fn () => $request->session()->get('warning'),
            ],
            'app' => [
                'name' => config('app.name'),
                'timezone' => config('app.timezone'),
                'session_lifetime_minutes' => (int) config('session.lifetime'),
            ],
            'company' => \App\Models\CompanySetting::current()->toSharedArray(),
        ];
    }
}
