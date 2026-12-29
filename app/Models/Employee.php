<?php

namespace App\Models;

use App\Enums\ContractType;
use App\Enums\EmployeeStatus;
use App\Enums\UserRole;
use App\Support\SensitiveData;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;

class Employee extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'employee_number',
        'full_name',
        'email',
        'phone',
        'birth_date',
        'address',
        'join_date',
        'status',
        'contract_type',
        'contract_start_date',
        'contract_end_date',
        'department_id',
        'position_id',
        'direct_supervisor_id',
        'nik_ktp',
        'npwp',
        'bpjs_number',
        'bank_name',
        'bank_account_name',
        'bank_account_number',
    ];

    /**
     * Disembunyikan dari serialisasi default agar data sensitif tidak pernah
     * bocor secara tidak sengaja ke Inertia/JSON/log.
     */
    protected $hidden = [
        'nik_ktp',
        'npwp',
        'bpjs_number',
        'bank_account_number',
    ];

    protected function casts(): array
    {
        return [
            'birth_date' => 'date:Y-m-d',
            'join_date' => 'date:Y-m-d',
            'contract_start_date' => 'date:Y-m-d',
            'contract_end_date' => 'date:Y-m-d',
            'status' => EmployeeStatus::class,
            'contract_type' => ContractType::class,
            'nik_ktp' => 'encrypted',
            'npwp' => 'encrypted',
            'bpjs_number' => 'encrypted',
            'bank_account_number' => 'encrypted',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (self $employee): void {
            if ($employee->isDirty('nik_ktp')) {
                $employee->nik_ktp_last4 = SensitiveData::extractLast4($employee->nik_ktp);
            }
            if ($employee->isDirty('npwp')) {
                $employee->npwp_last4 = SensitiveData::extractLast4($employee->npwp);
            }
            if ($employee->isDirty('bpjs_number')) {
                $employee->bpjs_number_last4 = SensitiveData::extractLast4($employee->bpjs_number);
            }
            if ($employee->isDirty('bank_account_number')) {
                $employee->bank_account_last4 = SensitiveData::extractLast4($employee->bank_account_number);
            }
        });
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    public function position(): BelongsTo
    {
        return $this->belongsTo(Position::class);
    }

    public function directSupervisor(): BelongsTo
    {
        return $this->belongsTo(self::class, 'direct_supervisor_id');
    }

    public function subordinates(): HasMany
    {
        return $this->hasMany(self::class, 'direct_supervisor_id');
    }

    public function user(): HasOne
    {
        return $this->hasOne(User::class);
    }

    public function contracts(): HasMany
    {
        return $this->hasMany(EmployeeContract::class)->orderByDesc('start_date')->orderByDesc('id');
    }

    public function activeContract(): HasOne
    {
        return $this->hasOne(EmployeeContract::class)->where('is_active', true);
    }

    public function placements(): HasMany
    {
        return $this->hasMany(EmployeePlacement::class)->orderByDesc('start_date')->orderByDesc('id');
    }

    public function activePlacement(): HasOne
    {
        return $this->hasOne(EmployeePlacement::class)->where('is_active', true);
    }

    /**
     * Pembatasan akses karyawan di level query (wajib dipakai di seluruh list/pencarian/dashboard).
     */
    public function scopeVisibleTo(Builder $query, User $user): Builder
    {
        if ($user->role->hasGlobalVisibility()) {
            return $query;
        }

        if ($user->role === UserRole::SUPERVISOR) {
            $regionIds = $user->managedRegionIds();
            $siteIds = $user->managedSiteIds();

            if (empty($regionIds) && empty($siteIds)) {
                return $query->whereRaw('1 = 0');
            }

            return $query->whereHas('activePlacement', function (Builder $placementQuery) use ($regionIds, $siteIds): void {
                $placementQuery->where(function (Builder $sub) use ($regionIds, $siteIds): void {
                    if (! empty($regionIds)) {
                        $sub->orWhereIn('region_id', $regionIds);
                    }
                    if (! empty($siteIds)) {
                        $sub->orWhereIn('site_id', $siteIds);
                    }
                });
            });
        }

        // Karyawan hanya melihat datanya sendiri
        if ($user->employee_id) {
            return $query->whereKey($user->employee_id);
        }

        return $query->whereRaw('1 = 0');
    }

    public function hasHistory(): bool
    {
        return $this->placements()->exists() || $this->contracts()->exists();
    }

    /**
     * Presentasi data karyawan aman berdasarkan hak akses viewer.
     * Hanya Super Admin & HR yang menerima data sensitif mentah.
     */
    public function toSafeArray(User $viewer, bool $includeDetail = false): array
    {
        $canViewSensitive = $viewer->canViewSensitiveData();
        $activePlacement = $this->relationLoaded('activePlacement') ? $this->activePlacement : null;

        $data = [
            'id' => $this->id,
            'employee_number' => $this->employee_number,
            'full_name' => $this->full_name,
            'email' => $this->email,
            'phone' => $this->phone,
            'birth_date' => $this->birth_date?->format('Y-m-d'),
            'address' => $this->address,
            'join_date' => $this->join_date?->format('Y-m-d'),
            'status' => $this->status?->value ?? $this->status,
            'status_label' => $this->status?->label() ?? (string) $this->status,
            'contract_type' => $this->contract_type?->value ?? $this->contract_type,
            'contract_start_date' => $this->contract_start_date?->format('Y-m-d'),
            'contract_end_date' => $this->contract_end_date?->format('Y-m-d'),
            'department_id' => $this->department_id,
            'department' => $this->relationLoaded('department') && $this->department ? [
                'id' => $this->department->id,
                'code' => $this->department->code,
                'name' => $this->department->name,
            ] : null,
            'position_id' => $this->position_id,
            'position' => $this->relationLoaded('position') && $this->position ? [
                'id' => $this->position->id,
                'code' => $this->position->code,
                'name' => $this->position->name,
            ] : null,
            'direct_supervisor_id' => $this->direct_supervisor_id,
            'direct_supervisor' => $this->relationLoaded('directSupervisor') && $this->directSupervisor ? [
                'id' => $this->directSupervisor->id,
                'employee_number' => $this->directSupervisor->employee_number,
                'full_name' => $this->directSupervisor->full_name,
            ] : null,
            'active_placement' => $activePlacement ? [
                'id' => $activePlacement->id,
                'office_id' => $activePlacement->office_id,
                'office_name' => $activePlacement->relationLoaded('office') ? $activePlacement->office?->name : null,
                'region_id' => $activePlacement->region_id,
                'region_name' => $activePlacement->relationLoaded('region') ? $activePlacement->region?->name : null,
                'site_id' => $activePlacement->site_id,
                'site_name' => $activePlacement->relationLoaded('site') ? $activePlacement->site?->name : null,
                'department_id' => $activePlacement->department_id,
                'department_name' => $activePlacement->relationLoaded('department') ? $activePlacement->department?->name : null,
                'position_id' => $activePlacement->position_id,
                'position_name' => $activePlacement->relationLoaded('position') ? $activePlacement->position?->name : null,
                'start_date' => $activePlacement->start_date?->format('Y-m-d'),
                'end_date' => $activePlacement->end_date?->format('Y-m-d'),
                'change_type' => $activePlacement->change_type?->value ?? $activePlacement->change_type,
            ] : null,
            'deleted_at' => $this->deleted_at?->toIso8601String(),
        ];

        if ($includeDetail) {
            $data['sensitive_visible'] = $canViewSensitive;
            $data['nik_ktp'] = $canViewSensitive
                ? $this->nik_ktp
                : SensitiveData::mask($this->nik_ktp_last4);
            $data['npwp'] = $canViewSensitive
                ? $this->npwp
                : SensitiveData::mask($this->npwp_last4);
            $data['bpjs_number'] = $canViewSensitive
                ? $this->bpjs_number
                : SensitiveData::mask($this->bpjs_number_last4);
            $data['bank_name'] = $this->bank_name;
            $data['bank_account_name'] = $canViewSensitive ? $this->bank_account_name : ($this->bank_account_name ? SensitiveData::MASKED_PLACEHOLDER : null);
            $data['bank_account_number'] = $canViewSensitive
                ? $this->bank_account_number
                : SensitiveData::mask($this->bank_account_last4);
        } else {
            // Pada daftar tabel, selalu tampilkan versi tersamar untuk keamanan layar
            $data['nik_ktp_masked'] = SensitiveData::mask($this->nik_ktp_last4);
        }

        return $data;
    }

    /**
     * Snapshot nilai untuk audit log (tanpa data sensitif mentah).
     */
    public function toAuditSnapshot(): array
    {
        return SensitiveData::sanitizeForAudit([
            'employee_number' => $this->employee_number,
            'full_name' => $this->full_name,
            'email' => $this->email,
            'phone' => $this->phone,
            'birth_date' => $this->birth_date?->format('Y-m-d'),
            'join_date' => $this->join_date?->format('Y-m-d'),
            'status' => $this->status?->value ?? $this->status,
            'contract_type' => $this->contract_type?->value ?? $this->contract_type,
            'contract_start_date' => $this->contract_start_date?->format('Y-m-d'),
            'contract_end_date' => $this->contract_end_date?->format('Y-m-d'),
            'department_id' => $this->department_id,
            'position_id' => $this->position_id,
            'direct_supervisor_id' => $this->direct_supervisor_id,
            'nik_ktp' => $this->nik_ktp_last4 ? 'XXXX'.$this->nik_ktp_last4 : null,
            'npwp' => $this->npwp_last4 ? 'XXXX'.$this->npwp_last4 : null,
            'bpjs_number' => $this->bpjs_number_last4 ? 'XXXX'.$this->bpjs_number_last4 : null,
            'bank_name' => $this->bank_name,
            'bank_account_number' => $this->bank_account_last4 ? 'XXXX'.$this->bank_account_last4 : null,
        ]) ?? [];
    }
}
