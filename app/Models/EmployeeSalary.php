<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class EmployeeSalary extends Model
{
    protected $fillable = [
        'employee_id',
        'base_salary_idr',
        'fixed_allowances',
        'meal_allowance_per_day_idr',
        'transport_allowance_per_day_idr',
        'effective_date',
        'end_date',
        'is_active',
        'notes',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'base_salary_idr' => 'integer',
            'fixed_allowances' => 'array',
            'meal_allowance_per_day_idr' => 'integer',
            'transport_allowance_per_day_idr' => 'integer',
            'effective_date' => 'date:Y-m-d',
            'end_date' => 'date:Y-m-d',
            'is_active' => 'boolean',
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
