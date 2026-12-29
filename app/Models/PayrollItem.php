<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

class PayrollItem extends Model
{
    protected $fillable = [
        'payroll_period_id',
        'employee_id',
        'office_id',
        'region_id',
        'site_id',
        'worked_days',
        'alpha_days',
        'late_minutes',
        'overtime_weekday_minutes',
        'overtime_weekend_minutes',
        'overtime_holiday_minutes',
        'base_salary_idr',
        'prorated_base_idr',
        'fixed_allowance_idr',
        'regional_allowance_idr',
        'variable_allowance_idr',
        'overtime_idr',
        'thr_bonus_idr',
        'adjustment_idr',
        'gross_income_idr',
        'bpjs_kes_emp_idr',
        'bpjs_kes_comp_idr',
        'bpjs_jht_emp_idr',
        'bpjs_jht_comp_idr',
        'bpjs_jp_emp_idr',
        'bpjs_jp_comp_idr',
        'bpjs_jkk_comp_idr',
        'bpjs_jkm_comp_idr',
        'ptkp_status',
        'ter_category',
        'ter_rate_percent',
        'is_last_tax_period',
        'pph21_idr',
        'attendance_deduction_idr',
        'loan_deduction_idr',
        'other_deduction_idr',
        'total_deduction_idr',
        'net_pay_idr',
        'total_company_cost_idr',
        'component_breakdown',
        'parameter_snapshot',
        'anomalies',
    ];

    protected function casts(): array
    {
        return [
            'worked_days' => 'integer',
            'alpha_days' => 'integer',
            'late_minutes' => 'integer',
            'overtime_weekday_minutes' => 'integer',
            'overtime_weekend_minutes' => 'integer',
            'overtime_holiday_minutes' => 'integer',
            'base_salary_idr' => 'integer',
            'prorated_base_idr' => 'integer',
            'fixed_allowance_idr' => 'integer',
            'regional_allowance_idr' => 'integer',
            'variable_allowance_idr' => 'integer',
            'overtime_idr' => 'integer',
            'thr_bonus_idr' => 'integer',
            'adjustment_idr' => 'integer',
            'gross_income_idr' => 'integer',
            'bpjs_kes_emp_idr' => 'integer',
            'bpjs_kes_comp_idr' => 'integer',
            'bpjs_jht_emp_idr' => 'integer',
            'bpjs_jht_comp_idr' => 'integer',
            'bpjs_jp_emp_idr' => 'integer',
            'bpjs_jp_comp_idr' => 'integer',
            'bpjs_jkk_comp_idr' => 'integer',
            'bpjs_jkm_comp_idr' => 'integer',
            'ter_rate_percent' => 'string',
            'is_last_tax_period' => 'boolean',
            'pph21_idr' => 'integer',
            'attendance_deduction_idr' => 'integer',
            'loan_deduction_idr' => 'integer',
            'other_deduction_idr' => 'integer',
            'total_deduction_idr' => 'integer',
            'net_pay_idr' => 'integer',
            'total_company_cost_idr' => 'integer',
            'component_breakdown' => 'array',
            'parameter_snapshot' => 'array',
            'anomalies' => 'array',
        ];
    }

    protected static function booted(): void
    {
        $guard = function (self $item): void {
            $period = PayrollPeriod::find($item->payroll_period_id);
            if ($period && $period->status === 'terkunci') {
                throw new LogicException('Rincian payroll pada periode terkunci tidak dapat diubah atau dihapus.');
            }
        };
        static::updating($guard);
        static::deleting($guard);
    }

    public function period(): BelongsTo
    {
        return $this->belongsTo(PayrollPeriod::class, 'payroll_period_id');
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    public function office(): BelongsTo
    {
        return $this->belongsTo(Office::class);
    }

    public function region(): BelongsTo
    {
        return $this->belongsTo(Region::class);
    }

    public function site(): BelongsTo
    {
        return $this->belongsTo(Site::class);
    }
}
