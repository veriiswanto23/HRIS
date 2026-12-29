<?php

namespace App\Http\Controllers;

use App\Enums\UserRole;
use App\Models\Employee;
use App\Models\EmployeeLoan;
use App\Models\EmployeeSalary;
use App\Models\EmployeeTaxBpjsProfile;
use App\Models\PayrollAdjustment;
use App\Models\PayrollItem;
use App\Models\PayrollParameter;
use App\Models\PayrollPeriod;
use App\Models\PtkpRate;
use App\Services\AuditLogger;
use App\Services\PayrollService;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class PayrollController extends Controller
{
    public function __construct(
        private readonly PayrollService $payrollService,
    ) {}

    /**
     * Supervisor & Karyawan DILARANG mengakses seluruh data payroll!
     */
    private function authorizePayrollAccess(Request $request): void
    {
        abort_unless(
            $request->user()->canAccessModule('payroll'),
            403,
            'Anda tidak memiliki hak akses untuk melihat data gaji/payroll.',
        );
    }

    public function index(Request $request): Response
    {
        $this->authorizePayrollAccess($request);

        $periods = PayrollPeriod::withCount('items')
            ->orderByDesc('period_month')
            ->paginate(12)
            ->withQueryString();

        return Inertia::render('Payroll/Index', [
            'periods' => $periods,
            'parameters' => PayrollParameter::orderBy('key')->orderByDesc('effective_date')->get(),
            'ptkpRates' => PtkpRate::orderBy('status')->get(),
            'loans' => EmployeeLoan::with('employee:id,employee_number,full_name')->orderByDesc('created_at')->limit(20)->get(),
            'adjustments' => PayrollAdjustment::with('employee:id,employee_number,full_name')->orderByDesc('created_at')->limit(20)->get(),
            'employees' => Employee::where('status', 'aktif')->orderBy('full_name')->get(['id', 'employee_number', 'full_name']),
            'canManage' => $request->user()->hasRole(UserRole::SUPER_ADMIN, UserRole::HR, UserRole::FINANCE),
        ]);
    }

    public function storePeriod(Request $request): RedirectResponse
    {
        $this->authorizePayrollAccess($request);

        $validated = $request->validate([
            'period_month' => ['required', 'regex:/^\d{4}-\d{2}$/', 'unique:payroll_periods,period_month'],
            'include_thr' => ['boolean'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        $start = Carbon::createFromFormat('Y-m', $validated['period_month'], 'Asia/Jakarta')->startOfMonth();
        $end = $start->copy()->endOfMonth();
        $payDate = $start->copy()->day(25);

        $period = PayrollPeriod::create([
            'period_month' => $validated['period_month'],
            'start_date' => $start->toDateString(),
            'end_date' => $end->toDateString(),
            'pay_date' => $payDate->toDateString(),
            'status' => 'draft',
            'include_thr' => (bool) ($validated['include_thr'] ?? false),
            'notes' => $validated['notes'] ?? null,
        ]);

        AuditLogger::log('payroll_period_created', $period, null, $period->toArray(), "Membuat periode payroll {$period->period_month}");

        return redirect()->route('payroll.show', $period)->with('success', "Periode payroll {$period->period_month} berhasil dibuat.");
    }

    public function show(Request $request, PayrollPeriod $period): Response
    {
        $this->authorizePayrollAccess($request);

        $items = PayrollItem::with(['employee:id,employee_number,full_name,bank_name,bank_account_last4', 'office:id,name', 'region:id,name', 'site:id,name'])
            ->where('payroll_period_id', $period->id)
            ->orderBy('employee_id')
            ->get()
            ->map(fn (PayrollItem $item) => [
                'id' => $item->id,
                'employee_id' => $item->employee_id,
                'employee_number' => $item->employee?->employee_number,
                'employee_name' => $item->employee?->full_name,
                'office_name' => $item->office?->name,
                'region_name' => $item->region?->name,
                'site_name' => $item->site?->name ?? 'Kantor Pusat',
                'worked_days' => $item->worked_days,
                'alpha_days' => $item->alpha_days,
                'gross_income_idr' => $item->gross_income_idr,
                'overtime_idr' => $item->overtime_idr,
                'thr_bonus_idr' => $item->thr_bonus_idr,
                'bpjs_emp_total_idr' => $item->bpjs_kes_emp_idr + $item->bpjs_jht_emp_idr + $item->bpjs_jp_emp_idr,
                'bpjs_comp_total_idr' => $item->bpjs_kes_comp_idr + $item->bpjs_jht_comp_idr + $item->bpjs_jp_comp_idr + $item->bpjs_jkk_comp_idr + $item->bpjs_jkm_comp_idr,
                'pph21_idr' => $item->pph21_idr,
                'ptkp_status' => $item->ptkp_status,
                'ter_rate_percent' => $item->ter_rate_percent,
                'loan_deduction_idr' => $item->loan_deduction_idr,
                'total_deduction_idr' => $item->total_deduction_idr,
                'net_pay_idr' => $item->net_pay_idr,
                'total_company_cost_idr' => $item->total_company_cost_idr,
                'anomalies' => $item->anomalies ?? [],
                'bank_name' => $item->employee?->bank_name,
                'bank_account_masked' => $item->employee?->bank_account_last4 ? '•••• '.$item->employee->bank_account_last4 : null,
                'payslip_url' => $period->status === 'terkunci' ? route('payslips.pdf', $item->id) : null,
            ]);

        // Rekap biaya payroll per wilayah
        $byRegion = $items->groupBy('region_name')->map(fn ($group, $region) => [
            'name' => $region ?: 'Tanpa Wilayah',
            'count' => $group->count(),
            'total_gross_idr' => $group->sum('gross_income_idr'),
            'total_net_pay_idr' => $group->sum('net_pay_idr'),
            'total_company_cost_idr' => $group->sum('total_company_cost_idr'),
        ])->values();

        return Inertia::render('Payroll/Show', [
            'period' => $period,
            'items' => $items,
            'byRegion' => $byRegion,
            'canExportBank' => $period->status === 'terkunci' && $request->user()->hasRole(UserRole::SUPER_ADMIN, UserRole::FINANCE),
            'bankSummary' => [
                'recipient_count' => $items->where('net_pay_idr', '>', 0)->count(),
                'total_transfer_idr' => $items->where('net_pay_idr', '>', 0)->sum('net_pay_idr'),
            ],
        ]);
    }

    public function calculate(Request $request, PayrollPeriod $period): RedirectResponse
    {
        $this->authorizePayrollAccess($request);
        $this->payrollService->calculatePeriod($period, $request->user());

        return back()->with('success', "Payroll periode {$period->period_month} berhasil dihitung ulang.");
    }

    public function markReviewed(Request $request, PayrollPeriod $period): RedirectResponse
    {
        $this->authorizePayrollAccess($request);
        if ($period->status === 'terkunci') {
            return back()->with('error', 'Periode sudah terkunci.');
        }
        $period->update(['status' => 'ditinjau']);

        return back()->with('success', "Periode {$period->period_month} ditandai sudah ditinjau.");
    }

    public function approve(Request $request, PayrollPeriod $period): RedirectResponse
    {
        $this->authorizePayrollAccess($request);
        if ($period->status === 'terkunci') {
            return back()->with('error', 'Periode sudah terkunci.');
        }
        $period->update([
            'status' => 'disetujui',
            'approved_by' => $request->user()->id,
            'approved_at' => now(),
        ]);

        AuditLogger::log('payroll_approved', $period, null, ['status' => 'disetujui'], "Menyetujui payroll {$period->period_month}");

        return back()->with('success', "Periode {$period->period_month} disetujui dan siap dikunci.");
    }

    public function lock(Request $request, PayrollPeriod $period): RedirectResponse
    {
        $this->authorizePayrollAccess($request);
        $this->payrollService->lockPeriod($period, $request->user());

        return back()->with('success', "Periode {$period->period_month} telah DIKUNCI permanen. Slip gaji & file transfer bank kini tersedia.");
    }

    public function storeLoan(Request $request): RedirectResponse
    {
        $this->authorizePayrollAccess($request);

        $validated = $request->validate([
            'employee_id' => ['required', 'exists:employees,id'],
            'loan_number' => ['required', 'string', 'max:50', 'unique:employee_loans,loan_number'],
            'principal_idr' => ['required', 'integer', 'min:10000'],
            'installment_idr' => ['required', 'integer', 'min:10000', 'lte:principal_idr'],
            'start_period' => ['required', 'regex:/^\d{4}-\d{2}$/'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        $loan = EmployeeLoan::create([
            ...$validated,
            'remaining_balance_idr' => $validated['principal_idr'],
            'status' => 'aktif',
            'created_by' => $request->user()->id,
        ]);

        AuditLogger::log('loan_created', $loan, null, $loan->toArray(), "Mencatat kasbon {$loan->loan_number}");

        return back()->with('success', "Kasbon {$loan->loan_number} berhasil dicatat.");
    }

    public function storeAdjustment(Request $request): RedirectResponse
    {
        $this->authorizePayrollAccess($request);

        $validated = $request->validate([
            'employee_id' => ['required', 'exists:employees,id'],
            'reference_period_month' => ['required', 'regex:/^\d{4}-\d{2}$/'],
            'target_period_month' => ['required', 'regex:/^\d{4}-\d{2}$/'],
            'type' => ['required', 'in:tambah,kurang'],
            'amount_idr' => ['required', 'integer', 'min:1'],
            'reason' => ['required', 'string', 'min:5', 'max:500'],
        ]);

        $adj = PayrollAdjustment::create([
            ...$validated,
            'created_by' => $request->user()->id,
        ]);

        AuditLogger::log('payroll_adjustment_created', $adj, null, $adj->toArray(), "Menambahkan penyesuaian payroll {$adj->reference_period_month} -> {$adj->target_period_month}");

        return back()->with('success', 'Transaksi penyesuaian berhasil dicatat untuk periode berikutnya.');
    }

    public function storeSalary(Request $request, Employee $employee): RedirectResponse
    {
        $this->authorizePayrollAccess($request);

        $validated = $request->validate([
            'base_salary_idr' => ['required', 'integer', 'min:0'],
            'meal_allowance_per_day_idr' => ['integer', 'min:0'],
            'transport_allowance_per_day_idr' => ['integer', 'min:0'],
            'effective_date' => ['required', 'date'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        DB::transaction(function () use ($employee, $validated, $request) {
            $newEff = Carbon::parse($validated['effective_date']);
            $prevRows = EmployeeSalary::where('employee_id', $employee->id)
                ->where('is_active', true)
                ->lockForUpdate()
                ->get();

            foreach ($prevRows as $prev) {
                $closeDate = $newEff->copy()->subDay();
                $safeEndDate = $closeDate->lt($prev->effective_date)
                    ? $prev->effective_date->format('Y-m-d')
                    : $closeDate->format('Y-m-d');
                $prev->update(['is_active' => false, 'end_date' => $safeEndDate]);
            }

            $sal = EmployeeSalary::create([
                'employee_id' => $employee->id,
                'base_salary_idr' => $validated['base_salary_idr'],
                'meal_allowance_per_day_idr' => $validated['meal_allowance_per_day_idr'] ?? 0,
                'transport_allowance_per_day_idr' => $validated['transport_allowance_per_day_idr'] ?? 0,
                'effective_date' => $validated['effective_date'],
                'is_active' => true,
                'notes' => $validated['notes'] ?? null,
                'created_by' => $request->user()->id,
            ]);

            AuditLogger::log('salary_updated', $employee, null, ['base_salary_idr' => $sal->base_salary_idr, 'effective_date' => $validated['effective_date']], "Memperbarui riwayat gaji {$employee->full_name}");
        });

        return back()->with('success', 'Riwayat gaji baru berhasil disimpan tanpa menimpa riwayat lama.');
    }

    public function storeParameter(Request $request): RedirectResponse
    {
        abort_unless($request->user()->hasRole(UserRole::SUPER_ADMIN, UserRole::FINANCE), 403);

        $validated = $request->validate([
            'key' => ['required', 'string', 'max:80'],
            'value' => ['required', 'string', 'max:120'],
            'value_type' => ['required', 'in:integer,decimal,string'],
            'effective_date' => ['required', 'date'],
            'source' => ['nullable', 'string', 'max:200'],
            'description' => ['nullable', 'string', 'max:500'],
        ]);

        $param = PayrollParameter::updateOrCreate(
            ['key' => $validated['key'], 'effective_date' => $validated['effective_date']],
            $validated,
        );

        AuditLogger::log('payroll_parameter_saved', $param, null, $param->toArray(), "Memperbarui parameter {$param->key} berlaku {$param->effective_date->format('Y-m-d')}");

        return back()->with('success', "Parameter {$param->key} berhasil disimpan.");
    }
}
