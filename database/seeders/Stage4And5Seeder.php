<?php

namespace Database\Seeders;

use App\Enums\EmployeeStatus;
use App\Models\Announcement;
use App\Models\Employee;
use App\Models\EmployeeLoan;
use App\Models\EmployeeSalary;
use App\Models\EmployeeTaxBpjsProfile;
use App\Models\PayrollParameter;
use App\Models\PayrollPeriod;
use App\Models\PtkpRate;
use App\Models\Region;
use App\Models\RegionalAllowance;
use App\Models\SalaryComponent;
use App\Models\TerBracket;
use App\Models\User;
use App\Services\PayrollService;
use Illuminate\Database\Seeder;

/**
 * Seeder parameter resmi Indonesia (BPJS, PTKP, TER PP 58/2023, PP 35/2021)
 * + data contoh development Tahap 4 & 5 berlabel [CONTOH].
 */
class Stage4And5Seeder extends Seeder
{
    public function run(): void
    {
        $eff = '2026-01-01';

        // 1. Parameter Payroll Bertanggal Berlaku (TIDAK PERNAH hardcode)
        $params = [
            ['key' => 'prorate_divisor_days', 'value' => '25', 'value_type' => 'integer', 'source' => 'Keputusan Perusahaan A1', 'description' => 'Pembagi prorata gaji & potongan alpha'],
            ['key' => 'overtime_hourly_divisor', 'value' => '173', 'value_type' => 'integer', 'source' => 'PP 35/2021 Pasal 32', 'description' => 'Pembagi upah lembur per jam'],
            ['key' => 'late_penalty_per_minute_idr', 'value' => '0', 'value_type' => 'integer', 'source' => 'Keputusan Perusahaan A3', 'description' => 'Denda terlambat per menit (Rp)'],
            ['key' => 'bpjs_kes_emp_rate_percent', 'value' => '1.00', 'value_type' => 'decimal', 'source' => 'Perpres 64/2020', 'description' => 'Iuran BPJS Kesehatan karyawan (%)'],
            ['key' => 'bpjs_kes_comp_rate_percent', 'value' => '4.00', 'value_type' => 'decimal', 'source' => 'Perpres 64/2020', 'description' => 'Iuran BPJS Kesehatan perusahaan (%)'],
            ['key' => 'bpjs_kes_salary_cap_idr', 'value' => '12000000', 'value_type' => 'integer', 'source' => 'Perpres 64/2020', 'description' => 'Batas atas upah BPJS Kesehatan (Rp)'],
            ['key' => 'bpjs_jht_emp_rate_percent', 'value' => '2.00', 'value_type' => 'decimal', 'source' => 'PP 46/2015', 'description' => 'Iuran JHT karyawan (%)'],
            ['key' => 'bpjs_jht_comp_rate_percent', 'value' => '3.70', 'value_type' => 'decimal', 'source' => 'PP 46/2015', 'description' => 'Iuran JHT perusahaan (%)'],
            ['key' => 'bpjs_jp_emp_rate_percent', 'value' => '1.00', 'value_type' => 'decimal', 'source' => 'PP 45/2015', 'description' => 'Iuran JP karyawan (%)'],
            ['key' => 'bpjs_jp_comp_rate_percent', 'value' => '2.00', 'value_type' => 'decimal', 'source' => 'PP 45/2015', 'description' => 'Iuran JP perusahaan (%)'],
            ['key' => 'bpjs_jp_salary_cap_idr', 'value' => '10547400', 'value_type' => 'integer', 'source' => 'BPJS TK 2025/2026', 'description' => 'Batas atas upah JP (Rp)'],
            ['key' => 'bpjs_jkk_default_rate_percent', 'value' => '0.24', 'value_type' => 'decimal', 'source' => 'PP 44/2015 (risiko sangat rendah)', 'description' => 'Tarif default JKK perusahaan (%)'],
            ['key' => 'bpjs_jkm_comp_rate_percent', 'value' => '0.30', 'value_type' => 'decimal', 'source' => 'PP 44/2015', 'description' => 'Iuran JKM perusahaan (%)'],
        ];
        foreach ($params as $p) {
            PayrollParameter::updateOrCreate(['key' => $p['key'], 'effective_date' => $eff], $p);
        }

        // 2. Tabel PTKP (PMK 101/2016 + kategori TER PP 58/2023)
        $ptkp = [
            ['TK/0', 'A', 54000000], ['TK/1', 'A', 58500000], ['K/0', 'A', 58500000],
            ['TK/2', 'B', 63000000], ['TK/3', 'B', 67500000], ['K/1', 'B', 63000000], ['K/2', 'B', 67500000],
            ['K/3', 'C', 72000000],
        ];
        foreach ($ptkp as [$status, $cat, $amount]) {
            PtkpRate::updateOrCreate(
                ['status' => $status, 'effective_date' => $eff],
                ['ter_category' => $cat, 'annual_amount_idr' => $amount],
            );
        }

        // 3. Tabel TER Bulanan PPh 21 Resmi PP 58/2023 (A, B, C)
        if (! TerBracket::where('effective_date', $eff)->exists()) {
            $terA = [
                [0, 5400000, '0.00'], [5400001, 5650000, '0.25'], [5650001, 5950000, '0.50'],
                [5950001, 6300000, '0.75'], [6300001, 6750000, '1.00'], [6750001, 7500000, '1.25'],
                [7500001, 8550000, '1.50'], [8550001, 9650000, '1.75'], [9650001, 10050000, '2.00'],
                [10050001, 10350000, '2.25'], [10350001, 10700000, '2.50'], [10700001, 11050000, '3.00'],
                [11050001, 11600000, '3.50'], [11600001, 12500000, '4.00'], [12500001, 13750000, '5.00'],
                [13750001, 15100000, '6.00'], [15100001, 16950000, '7.00'], [16950001, 19750000, '8.00'],
                [19750001, 24150000, '9.00'], [24150001, 26450000, '10.00'], [26450001, 28000000, '11.00'],
                [28000001, 30050000, '12.00'], [30050001, 32400000, '13.00'], [32400001, 35400000, '14.00'],
                [35400001, 39100000, '15.00'], [39100001, 43850000, '16.00'], [43850001, 47800000, '17.00'],
                [47800001, 51400000, '18.00'], [51400001, 56300000, '19.00'], [56300001, 62200000, '20.00'],
                [62200001, 68600000, '21.00'], [68600001, 77500000, '22.00'], [77500001, 89000000, '23.00'],
                [89000001, 103000000, '24.00'], [103000001, 125000000, '25.00'], [125000001, 157000000, '26.00'],
                [157000001, 206000000, '27.00'], [206000001, 337000000, '28.00'], [337000001, 454000000, '29.00'],
                [454000001, 550000000, '30.00'], [550000001, 695000000, '31.00'], [695000001, 910000000, '32.00'],
                [910000001, 1400000000, '33.00'], [1400000001, null, '34.00'],
            ];
            $terB = [
                [0, 6200000, '0.00'], [6200001, 6500000, '0.25'], [6500001, 6850000, '0.50'],
                [6850001, 7300000, '0.75'], [7300001, 9200000, '1.00'], [9200001, 10750000, '1.50'],
                [10750001, 11250000, '2.00'], [11250001, 11600000, '2.50'], [11600001, 12600000, '3.00'],
                [12600001, 13600000, '4.00'], [13600001, 14950000, '5.00'], [14950001, 16400000, '6.00'],
                [16400001, 18450000, '7.00'], [18450001, 21850000, '8.00'], [21850001, 26000000, '9.00'],
                [26000001, 27700000, '10.00'], [27700001, 29350000, '11.00'], [29350001, 31450000, '12.00'],
                [31450001, 33950000, '13.00'], [33950001, 37100000, '14.00'], [37100001, 41100000, '15.00'],
                [41100001, 45800000, '16.00'], [45800001, 49500000, '17.00'], [49500001, 53800000, '18.00'],
                [53800001, 58500000, '19.00'], [58500001, 64000000, '20.00'], [64000001, 71000000, '21.00'],
                [71000001, 80000000, '22.00'], [80000001, 93000000, '23.00'], [93000001, 109000000, '24.00'],
                [109000001, 129000000, '25.00'], [129000001, 163000000, '26.00'], [163000001, 211000000, '27.00'],
                [211000001, 374000000, '28.00'], [374000001, 459000000, '29.00'], [459000001, 555000000, '30.00'],
                [555000001, 704000000, '31.00'], [704000001, 957000000, '32.00'], [957000001, 1405000000, '33.00'],
                [1405000001, null, '34.00'],
            ];
            $terC = [
                [0, 6600000, '0.00'], [6600001, 6950000, '0.25'], [6950001, 7350000, '0.50'],
                [7350001, 7800000, '0.75'], [7800001, 8850000, '1.00'], [8850001, 9800000, '1.25'],
                [9800001, 10950000, '1.50'], [10950001, 11200000, '1.75'], [11200001, 12050000, '2.00'],
                [12050001, 12950000, '3.00'], [12950001, 14150000, '4.00'], [14150001, 15550000, '5.00'],
                [15550001, 17050000, '6.00'], [17050001, 19500000, '7.00'], [19500001, 22700000, '8.00'],
                [22700001, 26600000, '9.00'], [26600001, 28100000, '10.00'], [28100001, 30100000, '11.00'],
                [30100001, 32600000, '12.00'], [32600001, 35400000, '13.00'], [35400001, 38900000, '14.00'],
                [38900001, 43000000, '15.00'], [43000001, 47400000, '16.00'], [47400001, 51200000, '17.00'],
                [51200001, 55800000, '18.00'], [55800001, 60400000, '19.00'], [60400001, 66700000, '20.00'],
                [66700001, 74500000, '21.00'], [74500001, 83200000, '22.00'], [83200001, 95600000, '23.00'],
                [95600001, 110000000, '24.00'], [110000001, 134000000, '25.00'], [134000001, 169000000, '26.00'],
                [169000001, 221000000, '27.00'], [221000001, 390000000, '28.00'], [390000001, 463000000, '29.00'],
                [463000001, 561000000, '30.00'], [561000001, 709000000, '31.00'], [709000001, 965000000, '32.00'],
                [965000001, 1419000000, '33.00'], [1419000001, null, '34.00'],
            ];

            foreach (['A' => $terA, 'B' => $terB, 'C' => $terC] as $cat => $rows) {
                $bulk = array_map(fn ($r) => [
                    'category' => $cat,
                    'min_gross_idr' => $r[0],
                    'max_gross_idr' => $r[1],
                    'rate_percent' => $r[2],
                    'effective_date' => $eff,
                    'created_at' => now(),
                    'updated_at' => now(),
                ], $rows);
                TerBracket::insert($bulk);
            }
        }

        // 4. Master Komponen Gaji
        $components = [
            ['code' => 'GAPOK', 'name' => 'Gaji Pokok', 'category' => 'pendapatan_tetap', 'is_taxable' => true, 'is_bpjs_base' => true, 'is_prorated' => true],
            ['code' => 'TUNJ_JAB', 'name' => 'Tunjangan Jabatan', 'category' => 'pendapatan_tetap', 'is_taxable' => true, 'is_bpjs_base' => true, 'is_prorated' => false],
            ['code' => 'TUNJ_DAERAH', 'name' => 'Tunjangan Daerah / Site', 'category' => 'pendapatan_tetap', 'is_taxable' => true, 'is_bpjs_base' => false, 'is_prorated' => true],
            ['code' => 'UANG_MAKAN', 'name' => 'Uang Makan per Hadir', 'category' => 'pendapatan_variabel', 'is_taxable' => true, 'is_bpjs_base' => false, 'is_prorated' => false],
            ['code' => 'UANG_TRANS', 'name' => 'Uang Transport per Hadir', 'category' => 'pendapatan_variabel', 'is_taxable' => true, 'is_bpjs_base' => false, 'is_prorated' => false],
            ['code' => 'LEMBUR', 'name' => 'Upah Lembur (PP 35/2021)', 'category' => 'pendapatan_variabel', 'is_taxable' => true, 'is_bpjs_base' => false, 'is_prorated' => false],
            ['code' => 'THR', 'name' => 'Tunjangan Hari Raya', 'category' => 'pendapatan_variabel', 'is_taxable' => true, 'is_bpjs_base' => false, 'is_prorated' => true],
            ['code' => 'POT_ALPHA', 'name' => 'Potongan Alpha', 'category' => 'potongan', 'is_taxable' => false, 'is_bpjs_base' => false, 'is_prorated' => false],
            ['code' => 'POT_KASBON', 'name' => 'Angsuran Kasbon / Pinjaman', 'category' => 'potongan', 'is_taxable' => false, 'is_bpjs_base' => false, 'is_prorated' => false],
        ];
        foreach ($components as $c) {
            SalaryComponent::firstOrCreate(['code' => $c['code']], $c);
        }

        // 4b. Permission modul default per role (aman dijalankan di mode production)
        app(\App\Services\PermissionService::class)->seedDefaults();

        if (app()->isProduction()) {
            return;
        }

        // 5. Data Development [CONTOH]: Tunjangan Daerah per Wilayah (10 lokasi kerja)
        foreach (Region::all() as $reg) {
            $amt = match ($reg->code) {
                'WIL-KR' => 0,
                'WIL-TLPG-PRK', 'WIL-TLPG-GRS' => 400000,
                'WIL-TLPG-BWI' => 450000,
                'WIL-TLPG-MGS', 'WIL-IT-MGS' => 600000,
                'WIL-TLPG-LBK', 'WIL-TLPG-BMA' => 750000,
                'WIL-IT-MME', 'WIL-IT-TNU' => 1000000,
                default => 0,
            };
            RegionalAllowance::firstOrCreate(
                ['region_id' => $reg->id, 'site_id' => null, 'effective_date' => $eff],
                ['amount_idr' => $amt, 'is_active' => true, 'notes' => '[CONTOH] Tunjangan daerah wilayah'],
            );
        }

        $admin = User::where('email', 'admin@contoh.internal')->first();
        $employees = Employee::where('status', EmployeeStatus::AKTIF->value)->get();
        $ptkpCycle = ['TK/0', 'K/0', 'K/1', 'K/2', 'TK/1'];

        foreach ($employees as $i => $emp) {
            $baseSalary = match ($emp->employee_number) {
                'EMP-0001' => 18000000,
                'EMP-0002' => 14000000,
                'EMP-0004', 'EMP-0008' => 8500000,
                default => 6000000 + (($i % 3) * 500000),
            };
            $tunjJab = match ($emp->employee_number) {
                'EMP-0001' => 4000000,
                'EMP-0002' => 2500000,
                'EMP-0004', 'EMP-0008' => 1000000,
                default => 0,
            };

            EmployeeSalary::firstOrCreate(
                ['employee_id' => $emp->id, 'is_active' => true],
                [
                    'base_salary_idr' => $baseSalary,
                    'fixed_allowances' => $tunjJab > 0 ? ['TUNJ_JAB' => $tunjJab] : [],
                    'meal_allowance_per_day_idr' => 35000,
                    'transport_allowance_per_day_idr' => 25000,
                    'effective_date' => $eff,
                    'notes' => '[CONTOH] Gaji awal development',
                    'created_by' => $admin?->id,
                ],
            );

            // Sengaja biarkan EMP-0012 belum aktif BPJS agar anomali terlihat di layar peninjauan!
            $bpjsActive = $emp->employee_number !== 'EMP-0012';
            EmployeeTaxBpjsProfile::firstOrCreate(
                ['employee_id' => $emp->id, 'is_active' => true],
                [
                    'ptkp_status' => $ptkpCycle[$i % count($ptkpCycle)],
                    'bpjs_kes_active' => $bpjsActive,
                    'bpjs_tk_active' => $bpjsActive,
                    'bpjs_jkk_rate_percent' => '0.24',
                    'bpjs_jp_active' => $bpjsActive,
                    'effective_date' => $eff,
                ],
            );
        }

        // 1 contoh kasbon aktif untuk Andi (EMP-0005)
        $empAndi = Employee::where('employee_number', 'EMP-0005')->first();
        if ($empAndi) {
            EmployeeLoan::firstOrCreate(
                ['loan_number' => 'KSB-CONTOH-001'],
                [
                    'employee_id' => $empAndi->id,
                    'principal_idr' => 2000000,
                    'installment_idr' => 500000,
                    'remaining_balance_idr' => 2000000,
                    'start_period' => '2026-11',
                    'status' => 'aktif',
                    'notes' => '[CONTOH] Kasbon kebutuhan mendesak',
                    'created_by' => $admin?->id,
                ],
            );
        }

        // 6. Contoh 1 periode payroll TERKUNCI (2026-11) agar Slip Gaji PDF & File Transfer Bank langsung bisa diuji
        if ($admin && ! PayrollPeriod::where('period_month', '2026-11')->exists()) {
            $period = PayrollPeriod::create([
                'period_month' => '2026-11',
                'start_date' => '2026-11-01',
                'end_date' => '2026-11-30',
                'pay_date' => '2026-11-25',
                'status' => 'draft',
                'include_thr' => false,
                'notes' => '[CONTOH] Periode payroll November 2026 (terkunci untuk uji slip gaji & transfer bank)',
            ]);
            $payrollService = app(PayrollService::class);
            $payrollService->calculatePeriod($period, $admin);
            $payrollService->lockPeriod($period->fresh(), $admin);
        }

        // 7. Pengumuman HR [CONTOH]
        Announcement::firstOrCreate(
            ['title' => '[CONTOH] Jadwal Pembayaran Gaji & Pengisian Absensi Akhir Tahun'],
            [
                'content' => 'Pembayaran gaji dilakukan setiap tanggal 25. Pastikan seluruh pengajuan koreksi absensi, cuti, dan lembur telah disetujui sebelum penutupan periode.',
                'category' => 'pengumuman',
                'is_pinned' => true,
                'is_published' => true,
                'published_by' => $admin?->id,
                'published_at' => now(),
            ],
        );
    }
}
