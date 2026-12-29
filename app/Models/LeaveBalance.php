<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class LeaveBalance extends Model
{
    protected $fillable = [
        'employee_id',
        'leave_type_id',
        'year',
        'entitlement_days',
        'carry_over_days',
        'carried_expires_at',
        'used_days',
        'pending_days',
        'forfeited_days',
    ];

    protected function casts(): array
    {
        return [
            'year' => 'integer',
            'entitlement_days' => 'float',
            'carry_over_days' => 'float',
            'carried_expires_at' => 'date:Y-m-d',
            'used_days' => 'float',
            'pending_days' => 'float',
            'forfeited_days' => 'float',
        ];
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    public function leaveType(): BelongsTo
    {
        return $this->belongsTo(LeaveType::class);
    }

    public function logs(): HasMany
    {
        return $this->hasMany(LeaveBalanceLog::class)->orderByDesc('created_at')->orderByDesc('id');
    }

    /**
     * Sisa saldo efektif (carry-over hanya dihitung bila belum melewati tanggal hangus 30 Juni).
     */
    public function availableDays(?string $asOfDate = null): float
    {
        $asOf = $asOfDate ?? now('Asia/Jakarta')->toDateString();
        $validCarryOver = ($this->carried_expires_at && $asOf > $this->carried_expires_at->format('Y-m-d'))
            ? 0.0
            : (float) $this->carry_over_days;

        return max(
            0.0,
            round((float) $this->entitlement_days + $validCarryOver - (float) $this->used_days - (float) $this->forfeited_days, 2),
        );
    }
}
