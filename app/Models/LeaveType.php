<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class LeaveType extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'code',
        'name',
        'attendance_status',
        'annual_quota',
        'min_tenure_months',
        'deducts_balance',
        'allow_negative_balance',
        'requires_attachment',
        'attachment_required_after_days',
        'min_notice_days',
        'allow_retroactive',
        'max_retroactive_days',
        'max_carry_over_days',
        'carry_over_expiry_month',
        'requires_hr_approval',
        'is_paid',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'annual_quota' => 'integer',
            'min_tenure_months' => 'integer',
            'deducts_balance' => 'boolean',
            'allow_negative_balance' => 'boolean',
            'requires_attachment' => 'boolean',
            'attachment_required_after_days' => 'integer',
            'min_notice_days' => 'integer',
            'allow_retroactive' => 'boolean',
            'max_retroactive_days' => 'integer',
            'max_carry_over_days' => 'integer',
            'carry_over_expiry_month' => 'integer',
            'requires_hr_approval' => 'boolean',
            'is_paid' => 'boolean',
            'is_active' => 'boolean',
        ];
    }

    public function balances(): HasMany
    {
        return $this->hasMany(LeaveBalance::class);
    }

    public function requests(): HasMany
    {
        return $this->hasMany(LeaveRequest::class);
    }
}
