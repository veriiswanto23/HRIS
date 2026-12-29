<?php

namespace App\Models;

use App\Enums\UserRole;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class User extends Authenticatable
{
    use HasFactory, Notifiable;

    protected $fillable = [
        'name',
        'email',
        'password',
        'role',
        'use_custom_permissions',
        'employee_id',
        'is_active',
        'must_change_password',
        'password_changed_at',
        'last_login_at',
    ];

    protected $hidden = [
        'password',
        'remember_token',
        'two_factor_secret',
    ];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'role' => UserRole::class,
            'use_custom_permissions' => 'boolean',
            'is_active' => 'boolean',
            'must_change_password' => 'boolean',
            'password_changed_at' => 'datetime',
            'last_login_at' => 'datetime',
            'two_factor_enabled' => 'boolean',
            'two_factor_confirmed_at' => 'datetime',
        ];
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    public function modulePermissions(): HasMany
    {
        return $this->hasMany(UserModulePermission::class);
    }

    /**
     * @return array<string>
     */
    public function allowedModules(): array
    {
        return app(\App\Services\PermissionService::class)->getEffectiveModules($this);
    }

    public function canAccessModule(string $module): bool
    {
        return app(\App\Services\PermissionService::class)->canAccess($this, $module);
    }

    public function supervisorScopes(): HasMany
    {
        return $this->hasMany(SupervisorScope::class);
    }

    public function supervisedSites(): HasMany
    {
        return $this->hasMany(Site::class, 'supervisor_user_id');
    }

    public function hasRole(UserRole|string ...$roles): bool
    {
        $current = $this->role instanceof UserRole ? $this->role->value : (string) $this->role;

        foreach ($roles as $role) {
            $value = $role instanceof UserRole ? $role->value : $role;
            if ($current === $value) {
                return true;
            }
        }

        return false;
    }

    public function canViewSensitiveData(): bool
    {
        return $this->role instanceof UserRole && $this->role->canViewSensitiveData();
    }

    /**
     * Daftar region_id yang berada dalam tanggung jawab Supervisor.
     *
     * @return array<int>
     */
    public function managedRegionIds(): array
    {
        if (! $this->hasRole(UserRole::SUPERVISOR)) {
            return [];
        }

        return $this->supervisorScopes()
            ->whereNotNull('region_id')
            ->pluck('region_id')
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values()
            ->all();
    }

    /**
     * Daftar site_id yang berada dalam tanggung jawab Supervisor
     * (gabungan dari supervisor_scopes dan kolom sites.supervisor_user_id).
     *
     * @return array<int>
     */
    public function managedSiteIds(): array
    {
        if (! $this->hasRole(UserRole::SUPERVISOR)) {
            return [];
        }

        $scopedSiteIds = $this->supervisorScopes()
            ->whereNotNull('site_id')
            ->pluck('site_id')
            ->map(fn ($id) => (int) $id)
            ->all();

        $directSiteIds = $this->supervisedSites()
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->all();

        return array_values(array_unique(array_merge($scopedSiteIds, $directSiteIds)));
    }

    /**
     * Daftar semua site_id efektif yang dapat dilihat supervisor
     * (termasuk seluruh site di dalam region tanggung jawabnya).
     *
     * @return array<int>
     */
    public function effectiveVisibleSiteIds(): array
    {
        if ($this->role->hasGlobalVisibility()) {
            return Site::pluck('id')->map(fn ($id) => (int) $id)->all();
        }

        if (! $this->hasRole(UserRole::SUPERVISOR)) {
            return [];
        }

        $regionIds = $this->managedRegionIds();
        $siteIds = $this->managedSiteIds();

        $regionSiteIds = empty($regionIds)
            ? []
            : Site::whereIn('region_id', $regionIds)->pluck('id')->map(fn ($id) => (int) $id)->all();

        return array_values(array_unique(array_merge($siteIds, $regionSiteIds)));
    }
}
