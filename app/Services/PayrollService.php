<?php

namespace App\Services;

use App\Enums\EmployeeStatus;
use App\Models\AttendanceDailySummary;
use App\Models\Employee;
use App\Models\EmployeeLoan;
use App\Models\EmployeePlacement;
use App\Models\EmployeeSalary;
use App\Models\EmployeeTaxBpjsProfile;
use App\Models\LoanPayment;
use App\Models\OvertimeRequest;
use App\Models\PayrollAdjustment;
use App\Models\PayrollItem;
use App\Models\PayrollParameter;
use App\Models\PayrollPeriod;
use App\Models\PtkpRate;
use App\Models\RegionalAllowance;
use App\Models\TerBracket;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class PayrollService
{
    public function __construct(
        private readonly PayrollCalculator $calculator,
    ) {}

    /**
     * Memuat seluruh parameter payroll aktif pada tanggal tertentu.
     *
     * @return array<string, string>
     */
    public function loadParametersOn(string $asOfDate): array
    {
        $keys = PayrollParameter::distinct()->pluck('key')->all();
        $params = [];
        foreach ($keys as $key) {
            $params[$key] = PayrollParameter::getValueOn($key, $asOfDate, '0') ?? '0';
        }

        return $params;
    }

    public function calculatePeriod(PayrollPeriod $period, User $actor): PayrollPeriod
    {
        if ($period->status === 'terkunci') {
            throw ValidationException::withMessages([
                'status' => 'Periode payroll sudah terkunci dan tidak dapat dihitung ulang.',
            ]);
        }

        $startDate = $period->start_date->format('Y-m-d');
        $endDate = $period->end_date->format('Y-m-d');
        $params = $this->loadParametersOn($endDate);
        $divisor = max(1, (int) ($params['prorate_divisor_days'] ?? '25'));
        $isDecember = (int) $period->start_date->month === 12;

        $ptkpRates = PtkpRate::where('effective_date', '<=', $endDate)
            ->orderBy('effective_date')
            ->get()
            ->keyBy('status');

        $terRows = TerBracket::where('effective_date', '<=', $endDate)
            ->orderBy('min_gross_idr')
            ->get()
            ->groupBy('category');

        $employees = Employee::with(['activePlacement', 'user'])
            ->where(function ($q) use ($endDate) {
                $q->where('status', EmployeeStatus::AKTIF->value)
                    ->where('join_date', '<=', $endDate);
            })
            ->orderBy('full_name')
            ->get();

        return DB::transaction(function () use ($period, $employees, $params, $divisor, $startDate, $endDate, $isDecember, $ptkpRates, $terRows, $actor) {
            $totalGross = 0;
            $totalDed = 0;
            $totalNet = 0;
            $totalCost = 0;

            foreach ($employees as $emp) {
                $salary = EmployeeSalary::where('employee_id', $emp->id)
                    ->where('effective_date', '<=', $endDate)
                    ->orderByDesc('effective_date')
                    ->first();

                if (! $salary) {
                    continue;
                }

                $taxProfile = EmployeeTaxBpjsProfile::where('employee_id', $emp->id)
                    ->where('effective_date', '<=', $endDate)
                    ->orderByDesc('effective_date')
                    ->first();

                $ptkpStatus = $taxProfile?->ptkp_status ?? 'TK/0';
                $ptkpObj = $ptkpRates->get($ptkpStatus);
                $terCat = $ptkpObj?->ter_category ?? 'A';
                $ptkpAnnual = (int) ($ptkpObj?->annual_amount_idr ?? 54000000);

                $brackets = ($terRows->get($terCat) ?? collect())
                    ->map(fn ($b) => [
                        'min' => (int) $b->min_gross_idr,
                        'max' => $b->max_gross_idr !== null ? (int) $b->max_gross_idr : null,
                        'rate' => (string) $b->rate_percent,
                    ])
                    ->values()
                    ->all();

                // Absensi & lembur sah dari Tahap 2-3
                $summaries = AttendanceDailySummary::where('employee_id', $emp->id)
                    ->whereBetween('work_date', [$startDate, $endDate])
                    ->get();

                $workedDays = $summaries->whereIn('status', ['hadir', 'terlambat'])->count();
                $alphaDays = $summaries->where('status', 'alpha')->count();
                $lateMinutes = (int) $summaries->sum('late_minutes');

                $ots = OvertimeRequest::where('employee_id', $emp->id)
                    ->whereBetween('work_date', [$startDate, $endDate])
                    ->where('status', 'disetujui')
                    ->where('compensation_type', 'uang')
                    ->get();

                $otWk = (int) $ots->where('category', 'hari_kerja')->sum('approved_minutes');
                $otOff = (int) $ots->where('category', 'hari_libur_mingguan')->sum('approved_minutes');
                $otHol = (int) $ots->where('category', 'hari_libur_nasional')->sum('approved_minutes');

                // Hitung hari layak gaji (prorata masuk tengah bulan)
                $joinDate = Carbon::parse($emp->join_date);
                $eligibleDays = $joinDate->gt($period->start_date)
                    ? max(1, min($divisor, (int) $joinDate->diffInDaysFiltered(fn (Carbon $d) => ! $d->isWeekend(), $period->end_date) + 1))
                    : $divisor;

                // Prorata tunjangan daerah per site/region (Keputusan A2)
                $placements = EmployeePlacement::where('employee_id', $emp->id)
                    ->where('start_date', '<=', $endDate)
                    ->where(fn ($q) => $q->whereNull('end_date')->orWhere('end_date', '>=', $startDate))
                    ->orderBy('start_date')
                    ->get();

                $regionalSegments = [];
                foreach ($placements as $pl) {
                    $segStart = Carbon::parse($pl->start_date)->max($period->start_date);
                    $segEnd = $pl->end_date ? Carbon::parse($pl->end_date)->min($period->end_date) : $period->end_date;
                    $segDays = max(0, (int) $segStart->diffInDaysFiltered(fn (Carbon $d) => ! $d->isWeekend(), $segEnd) + 1);
                    if ($placements->count() === 1) {
                        $segDays = $eligibleDays;
                    }

                    $ra = RegionalAllowance::where('region_id', $pl->region_id)
                        ->where(fn ($q) => $q->where('site_id', $pl->site_id)->orWhereNull('site_id'))
                        ->where('effective_date', '<=', $endDate)
                        ->orderByRaw('site_id IS NULL')
                        ->orderByDesc('effective_date')
                        ->first();

                    if ($ra && $ra->amount_idr > 0) {
                        $regionalSegments[] = ['amount_idr' => (int) $ra->amount_idr, 'days' => min($segDays, $divisor)];
                    }
                }

                // Penyesuaian dari periode terkunci sebelumnya
                $adjustments = PayrollAdjustment::where('employee_id', $emp->id)
                    ->where('target_period_month', $period->period_month)
                    ->where('is_applied', false)
                    ->get();
                $adjTotal = 0;
                foreach ($adjustments as $adj) {
                    $adjTotal += $adj->type === 'tambah' ? (int) $adj->amount_idr : -1 * (int) $adj->amount_idr;
                }

                // Kasbon aktif
                $activeLoans = EmployeeLoan::where('employee_id', $emp->id)
                    ->where('status', 'aktif')
                    ->where('start_period', '<=', $period->period_month)
                    ->where('remaining_balance_idr', '>', 0)
                    ->get()
                    ->map(fn ($l) => ['id' => $l->id, 'installment_idr' => $l->installment_idr, 'remaining_balance_idr' => $l->remaining_balance_idr])
                    ->all();

                $prevItem = PayrollItem::where('employee_id', $emp->id)
                    ->where('payroll_period_id', '!=', $period->id)
                    ->orderByDesc('id')
                    ->first();

                // Akumulasi YTD jika masa pajak terakhir (Desember)
                $priorYtdGross = 0;
                $priorYtdJhtJp = 0;
                $priorYtdPph21 = 0;
                $ytdMonths = 1;
                if ($isDecember) {
                    $yearPrefix = $period->start_date->format('Y').'-';
                    $priorItems = PayrollItem::with('period')
                        ->where('employee_id', $emp->id)
                        ->whereHas('period', fn ($q) => $q->where('period_month', 'like', $yearPrefix.'%')->where('period_month', '<', $period->period_month))
                        ->get();
                    foreach ($priorItems as $pi) {
                        $priorYtdGross += (int) ($pi->component_breakdown['taxable_gross_idr'] ?? $pi->gross_income_idr);
                        $priorYtdJhtJp += (int) $pi->bpjs_jht_emp_idr + (int) $pi->bpjs_jp_emp_idr;
                        $priorYtdPph21 += (int) $pi->pph21_idr;
                    }
                    $ytdMonths = $priorItems->count() + 1;
                }

                $tenureMonths = max(0, (int) $joinDate->diffInMonths($period->end_date, false));

                $calc = $this->calculator->calculate([
                    'base_salary_idr' => $salary->base_salary_idr,
                    'fixed_allowances' => $salary->fixed_allowances ?? [],
                    'meal_allowance_per_day_idr' => $salary->meal_allowance_per_day_idr,
                    'transport_allowance_per_day_idr' => $salary->transport_allowance_per_day_idr,
                    'regional_segments' => $regionalSegments,
                    'eligible_work_days' => $eligibleDays,
                    'worked_days' => $workedDays,
                    'alpha_days' => $alphaDays,
                    'late_minutes' => $lateMinutes,
                    'overtime_weekday_minutes' => $otWk,
                    'overtime_weekend_minutes' => $otOff,
                    'overtime_holiday_minutes' => $otHol,
                    'include_thr' => (bool) $period->include_thr,
                    'tenure_months' => $tenureMonths,
                    'adjustment_idr' => $adjTotal,
                    'bpjs_kes_active' => (bool) ($taxProfile?->bpjs_kes_active ?? false),
                    'bpjs_tk_active' => (bool) ($taxProfile?->bpjs_tk_active ?? false),
                    'bpjs_jp_active' => (bool) ($taxProfile?->bpjs_jp_active ?? true),
                    'bpjs_jkk_rate_percent' => (string) ($taxProfile?->bpjs_jkk_rate_percent ?? '0.24'),
                    'is_last_tax_period' => $isDecember,
                    'prior_ytd_taxable_gross_idr' => $priorYtdGross,
                    'prior_ytd_jht_jp_emp_idr' => $priorYtdJhtJp,
                    'prior_ytd_pph21_idr' => $priorYtdPph21,
                    'ytd_months_worked' => $ytdMonths,
                    'ptkp_annual_idr' => $ptkpAnnual,
                    'active_loans' => $activeLoans,
                    'has_bank_account' => ! empty($emp->bank_account_last4),
                    'previous_net_pay_idr' => $prevItem?->net_pay_idr,
                ], $params, $brackets);

                $activePl = $emp->activePlacement;

                PayrollItem::updateOrCreate(
                    ['payroll_period_id' => $period->id, 'employee_id' => $emp->id],
                    [
                        'office_id' => $activePl?->office_id,
                        'region_id' => $activePl?->region_id,
                        'site_id' => $activePl?->site_id,
                        'overtime_weekday_minutes' => $otWk,
                        'overtime_weekend_minutes' => $otOff,
                        'overtime_holiday_minutes' => $otHol,
                        'ptkp_status' => $ptkpStatus,
                        'ter_category' => $terCat,
                        'parameter_snapshot' => $params,
                        ...$calc,
                    ],
                );

                $totalGross += $calc['gross_income_idr'];
                $totalDed += $calc['total_deduction_idr'];
                $totalNet += $calc['net_pay_idr'];
                $totalCost += $calc['total_company_cost_idr'];
            }

            $period->update([
                'status' => 'dihitung',
                'total_gross_idr' => $totalGross,
                'total_deduction_idr' => $totalDed,
                'total_net_pay_idr' => $totalNet,
                'total_company_cost_idr' => $totalCost,
                'calculated_by' => $actor->id,
                'calculated_at' => now(),
            ]);

            AuditLogger::log('payroll_calculated', $period, null, [
                'period_month' => $period->period_month,
                'total_gross_idr' => $totalGross,
                'total_net_pay_idr' => $totalNet,
            ], "Menghitung payroll periode {$period->period_month}", actor: $actor);

            return $period->fresh();
        });
    }

    /**
     * Mengunci periode payroll secara permanen & memotong saldo kasbon secara aktual.
     */
    public function lockPeriod(PayrollPeriod $period, User $actor): PayrollPeriod
    {
        if ($period->status === 'terkunci') {
            throw ValidationException::withMessages(['status' => 'Periode sudah terkunci.']);
        }
        if (! in_array($period->status, ['disetujui', 'dihitung', 'ditinjau'], true)) {
            throw ValidationException::withMessages(['status' => 'Hitung dan setujui payroll terlebih dahulu sebelum dikunci.']);
        }

        return DB::transaction(function () use ($period, $actor) {
            $items = PayrollItem::where('payroll_period_id', $period->id)->get();

            foreach ($items as $item) {
                // Potong sisa saldo kasbon aktif & catat di loan_payments
                if ($item->loan_deduction_idr > 0) {
                    $loans = EmployeeLoan::where('employee_id', $item->employee_id)
                        ->where('status', 'aktif')
                        ->where('start_period', '<=', $period->period_month)
                        ->where('remaining_balance_idr', '>', 0)
                        ->lockForUpdate()
                        ->get();

                    foreach ($loans as $loan) {
                        $pay = min((int) $loan->installment_idr, (int) $loan->remaining_balance_idr);
                        $newBal = (int) $loan->remaining_balance_idr - $pay;
                        $loan->update([
                            'remaining_balance_idr' => $newBal,
                            'status' => $newBal === 0 ? 'lunas' : 'aktif',
                        ]);
                        LoanPayment::create([
                            'employee_loan_id' => $loan->id,
                            'payroll_item_id' => $item->id,
                            'period_month' => $period->period_month,
                            'amount_idr' => $pay,
                            'balance_after_idr' => $newBal,
                            'created_at' => now(),
                        ]);
                    }
                }

                // Tandai adjustment sudah terpakai
                PayrollAdjustment::where('employee_id', $item->employee_id)
                    ->where('target_period_month', $period->period_month)
                    ->where('is_applied', false)
                    ->update(['is_applied' => true]);
            }

            $period->update([
                'status' => 'terkunci',
                'approved_by' => $period->approved_by ?? $actor->id,
                'approved_at' => $period->approved_at ?? now(),
                'locked_by' => $actor->id,
                'locked_at' => now(),
            ]);

            AuditLogger::log('payroll_locked', $period, null, [
                'period_month' => $period->period_month,
                'total_net_pay_idr' => $period->total_net_pay_idr,
            ], "Mengunci permanen payroll periode {$period->period_month}", actor: $actor);

            return $period->fresh();
        });
    }
}
