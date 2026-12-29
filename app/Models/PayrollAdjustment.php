<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PayrollAdjustment extends Model
{
    protected $fillable = [
        'employee_id',
        'reference_period_month',
        'target_period_month',
        'type',
        'amount_idr',
        'reason',
        'is_applied',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'amount_idr' => 'integer',
            'is_applied' => 'boolean',
        ];
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
