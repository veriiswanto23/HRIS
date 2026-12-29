<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class EmployeeLoan extends Model
{
    protected $fillable = [
        'employee_id',
        'loan_number',
        'principal_idr',
        'installment_idr',
        'remaining_balance_idr',
        'start_period',
        'status',
        'notes',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'principal_idr' => 'integer',
            'installment_idr' => 'integer',
            'remaining_balance_idr' => 'integer',
        ];
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    public function payments(): HasMany
    {
        return $this->hasMany(LoanPayment::class)->orderByDesc('created_at');
    }
}
