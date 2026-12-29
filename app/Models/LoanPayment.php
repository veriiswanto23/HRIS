<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class LoanPayment extends Model
{
    public $timestamps = false;

    protected $fillable = ['employee_loan_id', 'payroll_item_id', 'period_month', 'amount_idr', 'balance_after_idr', 'created_at'];

    protected function casts(): array
    {
        return [
            'amount_idr' => 'integer',
            'balance_after_idr' => 'integer',
            'created_at' => 'datetime',
        ];
    }

    public function loan(): BelongsTo
    {
        return $this->belongsTo(EmployeeLoan::class, 'employee_loan_id');
    }
}
