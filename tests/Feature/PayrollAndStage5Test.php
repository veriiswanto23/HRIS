<?php

namespace Tests\Feature;

use App\Enums\ContractType;
use App\Enums\EmployeeStatus;
use App\Enums\PlacementChangeType;
use App\Enums\UserRole;
use App\Models\AuditLog;
use App\Models\Department;
use App\Models\Employee;
use App\Models\EmployeeLoan;
use App\Models\EmployeePlacement;
use App\Models\EmployeeSalary;
use App\Models\EmployeeTaxBpjsProfile;
use App\Models\LoanPayment;
use App\Models\Office;
use App\Models\PayrollAdjustment;
use App\Models\PayrollItem;
use App\Models\PayrollPeriod;
use App\Models\Position;
use App\Models\ProfileChangeRequest;
use App\Models\Region;
use App\Models\Site;
use App\Models\User;
use App\Services\PayrollCalculator;
use App\Services\PayrollService;
use App\Services\TotpService;
use Database\Seeders\Stage4And5Seeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use LogicException;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Tests\TestCase;

class PayrollAndStage5Test extends TestCase
{
    use RefreshDatabase;

    private PayrollCalculator $calculator;

    private Office $office;

    private Region $region;

    private Site $site;

    private Department $dept;

    private Position $pos;

    private User $superAdmin;

    private User $hr;

    private User $finance;

    private User $supervisor;

    private User $empUserA;

    private User $empUserB;

    private Employee $empA;

    private Employee $empB;

    /** @var array<string, string> */
    private array $defaultParams;

    protected function setUp(): void
    {
        parent::setUp();

        $this->calculator = new PayrollCalculator;
        $this->defaultParams = [
            'prorate_divisor_days' => '25',
            'overtime_hourly_divisor' => '173',
            'late_penalty_per_minute_idr' => '0',
            'bpjs_kes_salary_cap_idr' => '12000000',
            'bpjs_kes_emp_rate_percent' => '1.00',
            'bpjs_kes_comp_rate_percent' => '4.00',
            'bpjs_jht_emp_rate_percent' => '2.00',
            'bpjs_jht_comp_rate_percent' => '3.70',
            'bpjs_jp_salary_cap_idr' => '10547400',
            'bpjs_jp_emp_rate_percent' => '1.00',
            'bpjs_jp_comp_rate_percent' => '2.00',
            'bpjs_jkk_default_rate_percent' => '0.24',
            'bpjs_jkm_comp_rate_percent' => '0.30',
        ];

        $this->office = Office::create(['code' => 'KP', 'name' => 'Kantor Pusat', 'is_active' => true]);
        $this->region = Region::create(['office_id' => $this->office->id, 'code' => 'REG-JKT', 'name' => 'Jabodetabek', 'is_active' => true]);
        $this->site = Site::create([
            'region_id' => $this->region->id,
            'code' => 'ST-01',
            'name' => 'Site Utama',
            'address' => 'Jakarta',
            'latitude' => -6.2,
            'longitude' => 106.8,
            'attendance_radius_meters' => 200,
            'is_active' => true,
        ]);
        $this->dept = Department::create(['code' => 'OPS', 'name' => 'Operasional', 'is_active' => true]);
        $this->pos = Position::create(['department_id' => $this->dept->id, 'code' => 'TEK', 'name' => 'Teknisi', 'is_active' => true]);

        $this->empA = Employee::create([
            'employee_number' => 'EMP-T01',
            'full_name' => 'Karyawan Satu',
            'email' => 'emp1@test.internal',
            'phone' => '0811111111',
            'join_date' => '2025-01-01',
            'status' => EmployeeStatus::AKTIF,
            'contract_type' => ContractType::PKWTT,
            'contract_start_date' => '2025-01-01',
            'department_id' => $this->dept->id,
            'position_id' => $this->pos->id,
            'bank_name' => 'BCA',
            'bank_account_number' => '1234567890',
            'bank_account_name' => 'Karyawan Satu',
            'bank_account_last4' => '7890',
        ]);

        $this->empB = Employee::create([
            'employee_number' => 'EMP-T02',
            'full_name' => 'Karyawan Dua',
            'email' => 'emp2@test.internal',
            'phone' => '0822222222',
            'join_date' => '2025-06-01',
            'status' => EmployeeStatus::AKTIF,
            'contract_type' => ContractType::PKWT,
            'contract_start_date' => '2025-06-01',
            'department_id' => $this->dept->id,
            'position_id' => $this->pos->id,
            'bank_name' => 'BCA',
            'bank_account_number' => '9876543210',
            'bank_account_name' => 'Karyawan Dua',
            'bank_account_last4' => '3210',
        ]);

        foreach ([$this->empA, $this->empB] as $emp) {
            EmployeePlacement::create([
                'employee_id' => $emp->id,
                'office_id' => $this->office->id,
                'region_id' => $this->region->id,
                'site_id' => $this->site->id,
                'department_id' => $this->dept->id,
                'position_id' => $this->pos->id,
                'change_type' => PlacementChangeType::AWAL,
                'start_date' => '2025-06-01',
                'is_active' => true,
            ]);
            EmployeeSalary::create([
                'employee_id' => $emp->id,
                'base_salary_idr' => 6000000,
                'meal_allowance_per_day_idr' => 25000,
                'transport_allowance_per_day_idr' => 20000,
                'effective_date' => '2025-06-01',
                'is_active' => true,
            ]);
            EmployeeTaxBpjsProfile::create([
                'employee_id' => $emp->id,
                'ptkp_status' => 'TK/0',
                'bpjs_kes_active' => true,
                'bpjs_tk_active' => true,
                'bpjs_jp_active' => true,
                'bpjs_jkk_rate_percent' => 0.24,
                'effective_date' => '2025-06-01',
                'is_active' => true,
            ]);
        }

        $pw = Hash::make('Password123!');
        $baseUser = ['password' => $pw, 'is_active' => true, 'must_change_password' => false];

        $this->superAdmin = User::create([...$baseUser, 'name' => 'Admin', 'email' => 'admin@test.internal', 'role' => UserRole::SUPER_ADMIN]);
        $this->hr = User::create([...$baseUser, 'name' => 'HR', 'email' => 'hr@test.internal', 'role' => UserRole::HR]);
        $this->finance = User::create([...$baseUser, 'name' => 'Finance', 'email' => 'fin@test.internal', 'role' => UserRole::FINANCE]);
        $this->supervisor = User::create([...$baseUser, 'name' => 'SPV', 'email' => 'spv@test.internal', 'role' => UserRole::COMMAND_CENTER]);
        $this->empUserA = User::create([...$baseUser, 'name' => 'User A', 'email' => 'a@test.internal', 'role' => UserRole::TEKNISI_CAM_GPS, 'employee_id' => $this->empA->id]);
        $this->empUserB = User::create([...$baseUser, 'name' => 'User B', 'email' => 'b@test.internal', 'role' => UserRole::TEKNISI_CAM_GPS, 'employee_id' => $this->empB->id]);
    }

    public function test_calculator_case_1_normal_full_month_half_up_exact_rupiah(): void
    {
        $res = $this->calculator->calculate([
            'base_salary_idr' => 6000000,
            'fixed_allowances' => [500000],
            'meal_allowance_per_day_idr' => 25000,
            'transport_allowance_per_day_idr' => 20000,
            'eligible_work_days' => 25,
            'worked_days' => 22,
            'bpjs_kes_active' => true,
            'bpjs_tk_active' => true,
            'bpjs_jp_active' => true,
            'has_bank_account' => true,
        ], $this->defaultParams, [
            ['min' => 7500001, 'max' => 8550000, 'rate' => '1.50'],
        ]);

        $this->assertSame(7490000, $res['gross_income_idr']);
        $this->assertSame(65000, $res['bpjs_kes_emp_idr']);
        $this->assertSame(260000, $res['bpjs_kes_comp_idr']);
        $this->assertSame(130000, $res['bpjs_jht_emp_idr']);
        $this->assertSame(240500, $res['bpjs_jht_comp_idr']);
        $this->assertSame(65000, $res['bpjs_jp_emp_idr']);
        $this->assertSame(130000, $res['bpjs_jp_comp_idr']);
        $this->assertSame(15600, $res['bpjs_jkk_comp_idr']);
        $this->assertSame(19500, $res['bpjs_jkm_comp_idr']);
        // 7_785_100 * 1.50% = 116_776.5 -> HALF_UP = 116_777
        $this->assertSame(116777, $res['pph21_idr']);
        $this->assertSame(376777, $res['total_deduction_idr']);
        $this->assertSame(7113223, $res['net_pay_idr']);
        $this->assertSame(8155600, $res['total_company_cost_idr']);
        $this->assertIsInt($res['net_pay_idr']);
    }

    public function test_calculator_case_2_mid_month_join_prorata(): void
    {
        $res = $this->calculator->calculate([
            'base_salary_idr' => 5000000,
            'eligible_work_days' => 10,
            'worked_days' => 10,
            'has_bank_account' => true,
        ], $this->defaultParams, []);

        $this->assertSame(2000000, $res['prorated_base_idr']);
        $this->assertSame(2000000, $res['gross_income_idr']);
    }

    public function test_calculator_case_3_mid_month_resign_and_pasal_17_last_tax_period(): void
    {
        $this->assertSame(9000000, PayrollCalculator::calculateAnnualPasal17(100000000));

        $res = $this->calculator->calculate([
            'base_salary_idr' => 10000000,
            'eligible_work_days' => 25,
            'worked_days' => 25,
            'is_last_tax_period' => true,
            'prior_ytd_taxable_gross_idr' => 110000000,
            'prior_ytd_jht_jp_emp_idr' => 0,
            'prior_ytd_pph21_idr' => 2400000,
            'ytd_months_worked' => 12,
            'ptkp_annual_idr' => 54000000,
            'has_bank_account' => true,
        ], $this->defaultParams, []);

        // Netto = 120M - 6M (biaya jabatan) = 114M; PKP = 60M; Pajak = 3M; dikurangi 2.4M = 600rb
        $this->assertSame(600000, $res['pph21_idr']);
    }

    public function test_calculator_case_4_mid_month_mutation_prorated_regional_allowance(): void
    {
        $res = $this->calculator->calculate([
            'base_salary_idr' => 5000000,
            'eligible_work_days' => 25,
            'worked_days' => 25,
            'regional_segments' => [
                ['amount_idr' => 1000000, 'days' => 10], // 400_000
                ['amount_idr' => 2000000, 'days' => 15], // 1_200_000
            ],
            'has_bank_account' => true,
        ], $this->defaultParams, []);

        $this->assertSame(1600000, $res['regional_allowance_idr']);
        $this->assertSame(6600000, $res['gross_income_idr']);
    }

    public function test_calculator_case_5_overtime_pp35_weekday_weekend_holiday(): void
    {
        $ot = PayrollCalculator::calculateOvertime(17300000, 120, 480, 600, '173');

        $this->assertSame(100000, $ot['hourly_base']);
        $this->assertSame(350000, $ot['weekday']);
        $this->assertSame(1700000, $ot['weekend']);
        $this->assertSame(2500000, $ot['holiday']);
        $this->assertSame(4550000, $ot['total']);
    }

    public function test_calculator_case_6_alpha_cuti_sakit_in_one_period(): void
    {
        $res = $this->calculator->calculate([
            'base_salary_idr' => 5000000,
            'eligible_work_days' => 25,
            'worked_days' => 20, // 2 alpha, 2 cuti, 1 sakit
            'alpha_days' => 2,
            'late_minutes' => 45, // default penalty = 0
            'has_bank_account' => true,
        ], $this->defaultParams, []);

        // 5_000_000 * 2 / 25 = 400_000
        $this->assertSame(400000, $res['attendance_deduction_idr']);
        $this->assertSame(0, $res['component_breakdown']['potongan']['potongan_terlambat']);
    }

    public function test_calculator_case_7_salary_above_bpjs_kes_and_jp_caps(): void
    {
        $res = $this->calculator->calculate([
            'base_salary_idr' => 15000000,
            'eligible_work_days' => 25,
            'worked_days' => 22,
            'bpjs_kes_active' => true,
            'bpjs_tk_active' => true,
            'bpjs_jp_active' => true,
            'has_bank_account' => true,
        ], $this->defaultParams, []);

        $this->assertSame(120000, $res['bpjs_kes_emp_idr']);
        $this->assertSame(480000, $res['bpjs_kes_comp_idr']);
        $this->assertSame(105474, $res['bpjs_jp_emp_idr']);
        $this->assertSame(210948, $res['bpjs_jp_comp_idr']);
        $this->assertSame(300000, $res['bpjs_jht_emp_idr']); // JHT tanpa batas atas
    }

    public function test_calculator_case_8_ter_categories_tk0_k0_k2(): void
    {
        $this->seed(Stage4And5Seeder::class);

        $gross = 10000000;
        $terA = \App\Models\TerBracket::where('category', 'A')->where('min_gross_idr', '<=', $gross)
            ->where(fn ($q) => $q->whereNull('max_gross_idr')->orWhere('max_gross_idr', '>=', $gross))->value('rate_percent');
        $terB = \App\Models\TerBracket::where('category', 'B')->where('min_gross_idr', '<=', $gross)
            ->where(fn ($q) => $q->whereNull('max_gross_idr')->orWhere('max_gross_idr', '>=', $gross))->value('rate_percent');
        $terC = \App\Models\TerBracket::where('category', 'C')->where('min_gross_idr', '<=', $gross)
            ->where(fn ($q) => $q->whereNull('max_gross_idr')->orWhere('max_gross_idr', '>=', $gross))->value('rate_percent');

        $this->assertNotNull($terA);
        $this->assertNotNull($terB);
        $this->assertNotNull($terC);
        $this->assertGreaterThan((float) $terB, (float) $terA);
        $this->assertGreaterThanOrEqual((float) $terC, (float) $terB);
    }

    public function test_calculator_case_9_thr_prorata_and_loan_deduction_cap(): void
    {
        $this->assertSame(3000000, PayrollCalculator::calculateThr(6000000, 6));
        $this->assertSame(6000000, PayrollCalculator::calculateThr(6000000, 12));

        $res = $this->calculator->calculate([
            'base_salary_idr' => 6000000,
            'include_thr' => true,
            'tenure_months' => 6,
            'active_loans' => [
                ['installment_idr' => 500000, 'remaining_balance_idr' => 200000],
            ],
            'has_bank_account' => true,
        ], $this->defaultParams, []);

        $this->assertSame(3000000, $res['thr_bonus_idr']);
        $this->assertSame(200000, $res['loan_deduction_idr']); // tidak boleh melebihi sisa saldo!
    }

    public function test_locked_period_immutability_loan_payment_and_next_period_adjustment(): void
    {
        $this->seed(Stage4And5Seeder::class);

        $loan = EmployeeLoan::create([
            'employee_id' => $this->empA->id,
            'loan_number' => 'KSB-TEST-001',
            'principal_idr' => 1000000,
            'installment_idr' => 400000,
            'remaining_balance_idr' => 1000000,
            'start_period' => '2026-10',
            'status' => 'aktif',
            'created_by' => $this->finance->id,
        ]);

        $period = PayrollPeriod::create([
            'period_month' => '2026-10',
            'start_date' => '2026-10-01',
            'end_date' => '2026-10-31',
            'pay_date' => '2026-10-25',
            'status' => 'draft',
        ]);

        $service = app(PayrollService::class);
        $period = $service->calculatePeriod($period, $this->finance);
        $period->update(['status' => 'disetujui']);
        $period = $service->lockPeriod($period, $this->finance);

        $this->assertSame('terkunci', $period->status);
        $this->assertSame(600000, $loan->fresh()->remaining_balance_idr);
        $this->assertSame(1, LoanPayment::where('employee_loan_id', $loan->id)->count());

        // Coba ubah periode terkunci -> wajib melempar LogicException
        $this->expectException(LogicException::class);
        $period->update(['notes' => 'mencoba mengubah data terkunci']);
    }

    public function test_rbac_payslip_anti_idor_and_bank_csv_checksum(): void
    {
        $this->seed(Stage4And5Seeder::class);

        $period = PayrollPeriod::create([
            'period_month' => '2026-09',
            'start_date' => '2026-09-01',
            'end_date' => '2026-09-30',
            'pay_date' => '2026-09-25',
            'status' => 'draft',
        ]);
        $service = app(PayrollService::class);
        $service->calculatePeriod($period, $this->finance);

        $itemA = PayrollItem::where('payroll_period_id', $period->id)->where('employee_id', $this->empA->id)->firstOrFail();
        $itemB = PayrollItem::where('payroll_period_id', $period->id)->where('employee_id', $this->empB->id)->firstOrFail();

        // Supervisor & Karyawan dilarang mengakses payroll
        $this->actingAs($this->supervisor)->get(route('payroll.index'))->assertForbidden();
        $this->actingAs($this->empUserA)->get(route('payroll.index'))->assertForbidden();
        $this->actingAs($this->supervisor)->get(route('payroll.show', $period->id))->assertForbidden();

        // Periode belum terkunci -> slip PDF & bank CSV wajib 403
        $this->actingAs($this->empUserA)->get(route('payslips.pdf', $itemA->id))->assertForbidden();
        $this->actingAs($this->finance)->get(route('payroll.bank-export', $period->id))->assertForbidden();

        // Kunci periode
        $period->update(['status' => 'disetujui']);
        $period = $service->lockPeriod($period, $this->finance);

        // Item terkunci tidak boleh diedit langsung
        try {
            $itemA->update(['net_pay_idr' => 99999999]);
            $this->fail('Seharusnya melempar LogicException saat mengubah PayrollItem terkunci.');
        } catch (LogicException) {
            $this->assertTrue(true);
        }

        // Anti-IDOR: Karyawan A tidak bisa unduh slip Karyawan B
        $this->actingAs($this->empUserA)->get(route('payslips.pdf', $itemB->id))->assertForbidden();

        // Karyawan A bisa unduh slip miliknya sendiri
        $pdfRes = $this->actingAs($this->empUserA)->get(route('payslips.pdf', $itemA->id));
        $pdfRes->assertOk();
        $this->assertStringContainsString('application/pdf', (string) $pdfRes->headers->get('Content-Type'));

        // HR dilarang ekspor file transfer bank (hanya Finance/Super Admin)
        $this->actingAs($this->hr)->get(route('payroll.bank-export', $period->id))->assertForbidden();

        // Finance ekspor bank CSV -> checksum wajib identik & tercatat di audit log
        $csvRes = $this->actingAs($this->finance)->get(route('payroll.bank-export', $period->id));
        $csvRes->assertOk();
        $csvContent = $csvRes->streamedContent();
        $lines = array_values(array_filter(array_map('str_getcsv', explode("\n", trim($csvContent))), fn ($l) => count($l) >= 5));

        $headerLine = $lines[1];
        $this->assertSame('HEADER', $headerLine[0]);
        $this->assertSame((string) $period->total_net_pay_idr, (string) $headerLine[3]);
        $this->assertTrue(AuditLog::where('action', 'bank_file_exported')->exists());

        // Pastikan adjustment bisa dibuat untuk periode berikutnya
        $adj = PayrollAdjustment::create([
            'employee_id' => $this->empA->id,
            'reference_period_month' => '2026-09',
            'target_period_month' => '2026-10',
            'type' => 'tambah',
            'amount_idr' => 150000,
            'reason' => 'Kurang bayar lembur periode September',
            'created_by' => $this->finance->id,
        ]);
        $this->assertFalse($adj->fresh()->is_applied);
    }

    public function test_excel_import_validation_and_overwrite_protection(): void
    {
        $spreadsheet = new Spreadsheet;
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->fromArray([
            ['nomor_induk', 'nama_lengkap', 'email', 'no_hp', 'tanggal_bergabung', 'jenis_kontrak', 'kode_departemen', 'kode_jabatan'],
            ['EMP-T01', 'Coba Timpa Tanpa Izin', 'overwrite@test.internal', '08111', '2026-01-01', 'PKWT', 'OPS', 'TEK'],
            ['EMP-BAD', 'Salah Tanggal', 'bad@test.internal', '08111', 'bukan-tanggal', 'PKWT', 'OPS', 'TEK'],
            ['EMP-NEW99', 'Karyawan Baru Valid', 'new99@test.internal', '08199', '2026-12-01', 'PKWT', 'OPS', 'TEK'],
        ], null, 'A1');

        $tmpPath = tempnam(sys_get_temp_dir(), 'hris_imp_').'.xlsx';
        (new Xlsx($spreadsheet))->save($tmpPath);
        $uploaded = new UploadedFile($tmpPath, 'karyawan.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true);

        $this->actingAs($this->hr)
            ->post(route('imports.employees'), ['file' => $uploaded, 'overwrite_existing' => false])
            ->assertRedirect()
            ->assertSessionHas('import_report', fn ($report) => $report['imported'] === 1 && count($report['failed']) === 2);

        // Pastikan EMP-T01 TIDAK tertimpa dan EMP-NEW99 berhasil dibuat
        $this->assertSame('Karyawan Satu', $this->empA->fresh()->full_name);
        $this->assertDatabaseHas('employees', ['employee_number' => 'EMP-NEW99', 'full_name' => 'Karyawan Baru Valid']);

        @unlink($tmpPath);
    }

    public function test_ess_profile_request_and_totp_2fa_security(): void
    {
        // ESS: karyawan ajukan perubahan no HP -> HR setujui -> data terupdate
        $this->actingAs($this->empUserA)->post(route('ess.profile-requests.store'), [
            'phone' => '081999888777',
            'reason' => 'Ganti nomor HP utama',
        ])->assertRedirect();

        $req = ProfileChangeRequest::firstOrFail();
        $this->actingAs($this->hr)->post(route('ess.profile-requests.review', $req->id), [
            'decision' => 'disetujui',
        ])->assertRedirect();

        $this->assertSame('081999888777', $this->empA->fresh()->phone);
        $this->assertTrue(AuditLog::where('action', 'profile_change_disetujui')->exists());

        // 2FA TOTP verification & hidden secret on User serialization
        $secret = TotpService::generateSecret();
        $code = TotpService::generateCode($secret);
        $this->assertTrue(TotpService::verifyCode($secret, $code));
        $this->assertFalse(TotpService::verifyCode($secret, '000000'));

        $this->finance->forceFill(['two_factor_secret' => 'SECRETVALUE', 'two_factor_enabled' => true])->save();
        $this->assertArrayNotHasKey('two_factor_secret', $this->finance->fresh()->toArray());
    }

    public function test_unified_settings_salary_regional_bulk_and_role_rbac(): void
    {
        // Supervisor & Karyawan ditolak 403 di /pengaturan
        $this->actingAs($this->supervisor)->get(route('settings.index'))->assertForbidden();
        $this->actingAs($this->empUserA)->get(route('settings.index'))->assertForbidden();

        // HR/Finance dapat membuka tab gaji, tapi tab role dipaksa kembali ke gaji (canManageUsers = false)
        $this->actingAs($this->hr)
            ->get(route('settings.index', ['tab' => 'role']))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Settings/Index')
                ->where('canManageUsers', false)
                ->where('activeTab', 'gaji'));

        // Super Admin dapat membuka tab role
        $this->actingAs($this->superAdmin)
            ->get(route('settings.index', ['tab' => 'role']))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Settings/Index')
                ->where('canManageUsers', true)
                ->where('activeTab', 'role'));

        // Update gaji karyawan secara append-only (termasuk jika effective_date sama dengan record lama)
        $this->actingAs($this->hr)
            ->post(route('settings.salaries.store', $this->empA->id), [
                'base_salary_idr' => 7500000,
                'tunj_jab_idr' => 500000,
                'meal_allowance_per_day_idr' => 30000,
                'transport_allowance_per_day_idr' => 25000,
                'effective_date' => '2025-06-01', // sama dengan setUp -> wajib aman dari CHECK constraint
                'notes' => 'Penyesuaian awal',
            ])
            ->assertRedirect();

        $this->assertSame(2, EmployeeSalary::where('employee_id', $this->empA->id)->count());
        $activeA = EmployeeSalary::where('employee_id', $this->empA->id)->where('is_active', true)->firstOrFail();
        $this->assertSame(7500000, $activeA->base_salary_idr);
        $this->assertSame(500000, $activeA->fixed_allowances['TUNJ_JAB']);

        // Update PTKP & BPJS karyawan
        $this->actingAs($this->finance)
            ->post(route('settings.tax-bpjs.store', $this->empA->id), [
                'ptkp_status' => 'K/2',
                'bpjs_kes_active' => true,
                'bpjs_tk_active' => true,
                'bpjs_jp_active' => false,
                'bpjs_jkk_rate_percent' => 0.54,
                'effective_date' => '2026-01-01',
            ])
            ->assertRedirect();

        $this->assertDatabaseHas('employee_tax_bpjs_profiles', [
            'employee_id' => $this->empA->id,
            'is_active' => true,
            'ptkp_status' => 'K/2',
            'bpjs_jp_active' => false,
        ]);

        // Simpan & toggle tunjangan daerah per wilayah
        $this->actingAs($this->finance)
            ->post(route('settings.regional-allowances.store'), [
                'region_id' => $this->region->id,
                'site_id' => null,
                'amount_idr' => 750000,
                'effective_date' => '2027-01-01',
                'is_active' => true,
                'notes' => 'Tunjangan Jabodetabek 2027',
            ])
            ->assertRedirect();

        $ra = \App\Models\RegionalAllowance::where('region_id', $this->region->id)->firstOrFail();
        $this->assertSame(750000, $ra->amount_idr);
        $this->actingAs($this->finance)
            ->patch(route('settings.regional-allowances.toggle', $ra->id))
            ->assertRedirect();
        $this->assertFalse($ra->fresh()->is_active);

        // Terapkan gaji pokok massal per wilayah (tanpa mengubah tunjangan existing)
        $this->actingAs($this->superAdmin)
            ->post(route('settings.bulk-salary.store'), [
                'region_id' => $this->region->id,
                'site_id' => null,
                'base_salary_idr' => 8000000,
                'update_allowances' => false,
                'effective_date' => '2027-01-01',
                'notes' => 'UMK 2027',
            ])
            ->assertRedirect();

        $activeAAfter = EmployeeSalary::where('employee_id', $this->empA->id)->where('is_active', true)->firstOrFail();
        $activeBAfter = EmployeeSalary::where('employee_id', $this->empB->id)->where('is_active', true)->firstOrFail();
        $this->assertSame(8000000, $activeAAfter->base_salary_idr);
        $this->assertSame(500000, $activeAAfter->fixed_allowances['TUNJ_JAB']); // tetap terjaga!
        $this->assertSame(8000000, $activeBAfter->base_salary_idr);
        $this->assertTrue(AuditLog::where('action', 'bulk_salary_updated_by_region')->exists());
    }

    public function test_role_and_user_module_permissions_with_server_enforcement(): void
    {
        app(\App\Services\PermissionService::class)->seedDefaults();

        // HR & Finance dilarang membuka tab permission atau mengubah permission role
        $this->actingAs($this->hr)
            ->post(route('settings.permissions.role.update'), ['role' => 'command_center', 'modules' => ['dashboard']])
            ->assertForbidden();
        $this->actingAs($this->hr)
            ->get(route('settings.index', ['tab' => 'permission']))
            ->assertInertia(fn ($page) => $page->where('activeTab', 'gaji'));

        // Default supervisor tidak punya akses payroll
        $this->actingAs($this->supervisor)->get(route('payroll.index'))->assertForbidden();

        // Super Admin memberikan modul payroll & reports ke role supervisor
        $this->actingAs($this->superAdmin)
            ->post(route('settings.permissions.role.update'), [
                'role' => 'command_center',
                'modules' => ['dashboard', 'reports', 'payroll'],
            ])
            ->assertRedirect();

        $this->assertTrue(AuditLog::where('action', 'role_permissions_updated')->exists());
        $this->actingAs($this->supervisor->fresh())->get(route('payroll.index'))->assertOk();
        $this->actingAs($this->supervisor->fresh())->get(route('reports.index'))->assertOk();

        // Super Admin mencabut modul imports dari role hr -> langsung 403
        $this->actingAs($this->superAdmin)
            ->post(route('settings.permissions.role.update'), [
                'role' => 'hr',
                'modules' => ['dashboard', 'employees', 'settings'],
            ])
            ->assertRedirect();
        $this->actingAs($this->hr->fresh())->get(route('imports.index'))->assertForbidden();

        // Override per-user: supervisor ini hanya boleh dashboard & reports (tanpa payroll)
        app(\App\Services\PermissionService::class)->syncUserModules(
            $this->supervisor,
            true,
            ['dashboard', 'reports'],
            $this->superAdmin,
        );
        $this->assertTrue(AuditLog::where('action', 'user_permissions_updated')->exists());
        $this->actingAs($this->supervisor->fresh())->get(route('reports.index'))->assertOk();
        $this->actingAs($this->supervisor->fresh())->get(route('payroll.index'))->assertForbidden();

        // Super Admin tidak bisa mengunci dirinya sendiri
        $this->actingAs($this->superAdmin)
            ->post(route('settings.permissions.role.update'), ['role' => 'super_admin', 'modules' => []])
            ->assertRedirect();
        $this->assertTrue($this->superAdmin->fresh()->canAccessModule('payroll'));
        $this->assertTrue($this->superAdmin->fresh()->canAccessModule('settings'));
    }

    public function test_company_settings_logo_favicon_and_certificate_pdf(): void
    {
        \Illuminate\Support\Facades\Storage::fake('local');

        // Finance / Supervisor / Karyawan dilarang mengubah profil perusahaan
        $this->actingAs($this->finance)
            ->post(route('settings.company.update'), ['name' => 'Unauthorized'])
            ->assertForbidden();
        $this->actingAs($this->supervisor)
            ->post(route('settings.company.update'), ['name' => 'Unauthorized'])
            ->assertForbidden();

        // HR dapat menyimpan identitas, alamat, penandatangan, logo & favicon
        $logo = UploadedFile::fake()->image('logo.png', 200, 200);
        $favicon = UploadedFile::fake()->image('favicon.png', 64, 64);

        $this->actingAs($this->hr)
            ->post(route('settings.company.update'), [
                'name' => 'PT Maju Bersama Nusantara',
                'tagline' => 'Mitra Terpercaya Indonesia',
                'address' => 'Jl. Merdeka No. 10',
                'city' => 'Surabaya',
                'province' => 'Jawa Timur',
                'postal_code' => '60111',
                'phone' => '(031) 555-8888',
                'email' => 'info@majubersama.internal',
                'website' => 'https://majubersama.internal',
                'npwp' => '02.345.678.9-601.000',
                'signatory_name' => 'Budi Santoso',
                'signatory_title' => 'Direktur HR',
                'footer_note' => 'Dokumen sah sistem HRIS.',
                'logo' => $logo,
                'favicon' => $favicon,
            ])
            ->assertRedirect();

        $company = \App\Models\CompanySetting::current();
        $this->assertSame('PT Maju Bersama Nusantara', $company->name);
        $this->assertNotNull($company->logo_path);
        $this->assertNotNull($company->favicon_path);
        $this->assertStringStartsWith('data:image/', (string) $company->logoDataUri());
        $this->assertTrue(AuditLog::where('action', 'company_settings_updated')->exists());

        // Endpoint publik logo & favicon merespons 200 dengan header nosniff
        $this->get(route('brand.logo'))->assertOk()->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->get(route('brand.favicon'))->assertOk()->assertHeader('X-Content-Type-Options', 'nosniff');

        // Anti-IDOR Surat Keterangan Kerja PDF: karyawan A tidak boleh cetak surat karyawan B
        $this->actingAs($this->empUserA)->get(route('employees.certificate.pdf', $this->empB->id))->assertForbidden();

        // Karyawan A & HR dapat mencetak Surat Keterangan Kerja PDF
        $certRes = $this->actingAs($this->empUserA)->get(route('employees.certificate.pdf', $this->empA->id));
        $certRes->assertOk();
        $this->assertStringContainsString('application/pdf', (string) $certRes->headers->get('Content-Type'));
    }

    public function test_seeder_loads_10_regions_and_6_roles(): void
    {
        $this->seed(\Database\Seeders\DatabaseSeeder::class);
        $this->seed(\Database\Seeders\Stage2Seeder::class);
        $this->seed(\Database\Seeders\Stage3Seeder::class);
        $this->seed(\Database\Seeders\Stage4And5Seeder::class);

        $expectedRegions = [
            'Kantor Regional',
            'Terminal LPG Tj. Perak',
            'Terminal LPG MEM Gresik',
            'Terminal LPG Banyuwangi',
            'Terminal LPG Manggis',
            'Terminal LPG Bima',
            'Terminal LPG Lombok',
            'Integrated Terminal Manggis',
            'Integrated Terminal Maumere',
            'Integrated Terminal Tenau',
        ];

        $seededNames = Region::pluck('name')->all();
        foreach ($expectedRegions as $name) {
            $this->assertContains($name, $seededNames, "Wilayah {$name} tidak ditemukan di seeder.");
        }

        $expectedRoles = [
            'super_admin',
            'hr',
            'finance',
            'teknisi_cam_gps',
            'control_room',
            'command_center',
        ];
        $this->assertSame($expectedRoles, UserRole::values());

        $seededRoles = User::pluck('role')->map(fn ($r) => $r->value)->unique()->all();
        foreach ($expectedRoles as $role) {
            $this->assertContains($role, $seededRoles, "Role {$role} belum memiliki akun seed.");
        }
    }
}
