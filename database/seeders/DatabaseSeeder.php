<?php

namespace Database\Seeders;

use App\Enums\ContractType;
use App\Enums\EmployeeStatus;
use App\Enums\PlacementChangeType;
use App\Enums\UserRole;
use App\Models\Department;
use App\Models\Employee;
use App\Models\EmployeeContract;
use App\Models\EmployeePlacement;
use App\Models\Office;
use App\Models\Position;
use App\Models\Region;
use App\Models\Site;
use App\Models\SupervisorScope;
use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

/**
 * SEED DATA DEVELOPMENT — HANYA CONTOH!
 * Dilarang dijalankan di produksi. Data karyawan diberi label jelas [CONTOH].
 */
class DatabaseSeeder extends Seeder
{
    public const DEFAULT_DEV_PASSWORD = 'Password123!';

    public function run(): void
    {
        if (app()->isProduction()) {
            $this->command?->warn('DatabaseSeeder contoh dilewati di environment produksi.');

            return;
        }

        // 1. Kantor induk default (silakan buat/ubah pembagian kantor sendiri di Master Organisasi)
        $officeReg = Office::firstOrCreate(
            ['code' => 'KTR-REG'],
            [
                'name' => 'Kantor Regional',
                'address' => 'Surabaya, Jawa Timur',
                'phone' => null,
                'is_active' => true,
            ]
        );

        // 2. 10 Wilayah / Lokasi Kerja Karyawan
        $regionDefs = [
            ['code' => 'WIL-KR', 'name' => 'Kantor Regional', 'description' => 'Lokasi kerja Kantor Regional'],
            ['code' => 'WIL-TLPG-PRK', 'name' => 'Terminal LPG Tj. Perak', 'description' => 'Terminal LPG Tanjung Perak, Surabaya'],
            ['code' => 'WIL-TLPG-GRS', 'name' => 'Terminal LPG MEM Gresik', 'description' => 'Terminal LPG MEM Gresik, Jawa Timur'],
            ['code' => 'WIL-TLPG-BWI', 'name' => 'Terminal LPG Banyuwangi', 'description' => 'Terminal LPG Banyuwangi, Jawa Timur'],
            ['code' => 'WIL-TLPG-MGS', 'name' => 'Terminal LPG Manggis', 'description' => 'Terminal LPG Manggis, Karangasem, Bali'],
            ['code' => 'WIL-TLPG-BMA', 'name' => 'Terminal LPG Bima', 'description' => 'Terminal LPG Bima, Nusa Tenggara Barat'],
            ['code' => 'WIL-TLPG-LBK', 'name' => 'Terminal LPG Lombok', 'description' => 'Terminal LPG Lombok, Nusa Tenggara Barat'],
            ['code' => 'WIL-IT-MGS', 'name' => 'Integrated Terminal Manggis', 'description' => 'Integrated Terminal Manggis, Karangasem, Bali'],
            ['code' => 'WIL-IT-MME', 'name' => 'Integrated Terminal Maumere', 'description' => 'Integrated Terminal Maumere, Sikka, NTT'],
            ['code' => 'WIL-IT-TNU', 'name' => 'Integrated Terminal Tenau', 'description' => 'Integrated Terminal Tenau, Kupang, NTT'],
        ];

        $regions = [];
        foreach ($regionDefs as $def) {
            $regions[$def['code']] = Region::firstOrCreate(
                ['code' => $def['code']],
                [
                    'office_id' => $officeReg->id,
                    'name' => $def['name'],
                    'description' => $def['description'],
                    'is_active' => true,
                ]
            );
        }

        // 3. Departemen & Jabatan
        $deptOps = Department::firstOrCreate(['code' => 'OPS'], ['name' => '[CONTOH] Operasional Terminal', 'description' => 'Monitoring & dukungan operasional lokasi terminal']);
        $deptHr = Department::firstOrCreate(['code' => 'HR'], ['name' => '[CONTOH] SDM & Umum', 'description' => 'Pengelolaan karyawan dan administrasi']);
        $deptFin = Department::firstOrCreate(['code' => 'FIN'], ['name' => '[CONTOH] Keuangan', 'description' => 'Pengelolaan anggaran dan pembayaran']);
        $deptTek = Department::firstOrCreate(['code' => 'TEK'], ['name' => '[CONTOH] Teknik Cam / GPS', 'description' => 'Pemeliharaan perangkat kamera & GPS lapangan']);

        $posMgr = Position::firstOrCreate(['code' => 'MGR'], ['department_id' => $deptOps->id, 'name' => 'Manajer Operasional', 'level' => 2]);
        $posHr = Position::firstOrCreate(['code' => 'HR-MGR'], ['department_id' => $deptHr->id, 'name' => 'Manajer HR', 'level' => 2]);
        $posFin = Position::firstOrCreate(['code' => 'FIN-STF'], ['department_id' => $deptFin->id, 'name' => 'Staf Finance', 'level' => 4]);
        $posCc = Position::firstOrCreate(['code' => 'CMD-CTR'], ['department_id' => $deptOps->id, 'name' => 'Command Center', 'level' => 3]);
        $posCr = Position::firstOrCreate(['code' => 'CTRL-RM'], ['department_id' => $deptOps->id, 'name' => 'Control Room', 'level' => 4]);
        $posTek = Position::firstOrCreate(['code' => 'TEK-CG'], ['department_id' => $deptTek->id, 'name' => 'Teknisi Cam / GPS', 'level' => 5]);

        // 4. Akun-akun role development (Super Admin, HR, Finance, Command Center, Control Room, Teknisi Cam / GPS)
        $pw = Hash::make(self::DEFAULT_DEV_PASSWORD);

        $admin = User::firstOrCreate(
            ['email' => 'admin@contoh.internal'],
            ['name' => '[CONTOH] Super Admin', 'password' => $pw, 'role' => UserRole::SUPER_ADMIN, 'is_active' => true, 'must_change_password' => false]
        );
        $hrUser = User::firstOrCreate(
            ['email' => 'hr@contoh.internal'],
            ['name' => '[CONTOH] Sari Wijaya (HR)', 'password' => $pw, 'role' => UserRole::HR, 'is_active' => true, 'must_change_password' => false]
        );
        User::firstOrCreate(
            ['email' => 'finance@contoh.internal'],
            ['name' => '[CONTOH] Hendra Kusuma (Finance)', 'password' => $pw, 'role' => UserRole::FINANCE, 'is_active' => true, 'must_change_password' => false]
        );
        $cmdCenter = User::firstOrCreate(
            ['email' => 'command.center@contoh.internal'],
            ['name' => '[CONTOH] Budi Santoso (Command Center)', 'password' => $pw, 'role' => UserRole::COMMAND_CENTER, 'is_active' => true, 'must_change_password' => false]
        );
        $ctrlRoom = User::firstOrCreate(
            ['email' => 'control.room@contoh.internal'],
            ['name' => '[CONTOH] Dedi Pratama (Control Room)', 'password' => $pw, 'role' => UserRole::CONTROL_ROOM, 'is_active' => true, 'must_change_password' => false]
        );

        // 5. Site (dengan koordinat GPS & radius absensi untuk 10 wilayah)
        $siteDefs = [
            ['code' => 'SITE-KR01', 'region' => 'WIL-KR', 'name' => 'Site Kantor Regional', 'address' => 'Surabaya, Jawa Timur', 'lat' => -7.2574719, 'lng' => 112.7520883, 'radius' => 150, 'schedule_type' => 'non_shift', 'spv' => $cmdCenter->id],
            ['code' => 'SITE-TLPG-PRK', 'region' => 'WIL-TLPG-PRK', 'name' => 'Site Terminal LPG Tj. Perak', 'address' => 'Kawasan Pelabuhan Tanjung Perak, Surabaya', 'lat' => -7.2041000, 'lng' => 112.7347000, 'radius' => 200, 'schedule_type' => 'shift', 'spv' => $ctrlRoom->id],
            ['code' => 'SITE-TLPG-GRS', 'region' => 'WIL-TLPG-GRS', 'name' => 'Site Terminal LPG MEM Gresik', 'address' => 'Kawasan Industri Gresik, Jawa Timur', 'lat' => -7.1566500, 'lng' => 112.6555000, 'radius' => 200, 'schedule_type' => 'shift', 'spv' => $cmdCenter->id],
            ['code' => 'SITE-TLPG-BWI', 'region' => 'WIL-TLPG-BWI', 'name' => 'Site Terminal LPG Banyuwangi', 'address' => 'Banyuwangi, Jawa Timur', 'lat' => -8.2192335, 'lng' => 114.3692267, 'radius' => 200, 'schedule_type' => 'shift', 'spv' => null],
            ['code' => 'SITE-TLPG-MGS', 'region' => 'WIL-TLPG-MGS', 'name' => 'Site Terminal LPG Manggis', 'address' => 'Manggis, Karangasem, Bali', 'lat' => -8.5042000, 'lng' => 115.5150000, 'radius' => 200, 'schedule_type' => 'shift', 'spv' => null],
            ['code' => 'SITE-TLPG-BMA', 'region' => 'WIL-TLPG-BMA', 'name' => 'Site Terminal LPG Bima', 'address' => 'Bima, Nusa Tenggara Barat', 'lat' => -8.4606000, 'lng' => 118.7277000, 'radius' => 200, 'schedule_type' => 'non_shift', 'spv' => null],
            ['code' => 'SITE-TLPG-LBK', 'region' => 'WIL-TLPG-LBK', 'name' => 'Site Terminal LPG Lombok', 'address' => 'Lombok, Nusa Tenggara Barat', 'lat' => -8.6500000, 'lng' => 116.1000000, 'radius' => 200, 'schedule_type' => 'non_shift', 'spv' => null],
            ['code' => 'SITE-IT-MGS', 'region' => 'WIL-IT-MGS', 'name' => 'Site Integrated Terminal Manggis', 'address' => 'Manggis, Karangasem, Bali', 'lat' => -8.5060000, 'lng' => 115.5180000, 'radius' => 220, 'schedule_type' => 'non_shift', 'spv' => null],
            ['code' => 'SITE-IT-MME', 'region' => 'WIL-IT-MME', 'name' => 'Site Integrated Terminal Maumere', 'address' => 'Maumere, Sikka, NTT', 'lat' => -8.6211000, 'lng' => 122.2156000, 'radius' => 220, 'schedule_type' => 'non_shift', 'spv' => null],
            ['code' => 'SITE-IT-TNU', 'region' => 'WIL-IT-TNU', 'name' => 'Site Integrated Terminal Tenau', 'address' => 'Tenau, Kupang, NTT', 'lat' => -10.1972000, 'lng' => 123.5249000, 'radius' => 220, 'schedule_type' => 'non_shift', 'spv' => null],
        ];

        $sites = [];
        foreach ($siteDefs as $s) {
            $sites[$s['code']] = Site::firstOrCreate(
                ['code' => $s['code']],
                [
                    'region_id' => $regions[$s['region']]->id,
                    'name' => $s['name'],
                    'address' => $s['address'],
                    'latitude' => $s['lat'],
                    'longitude' => $s['lng'],
                    'attendance_radius_meters' => $s['radius'],
                    'schedule_type' => $s['schedule_type'],
                    'supervisor_user_id' => $s['spv'],
                ]
            );
        }

        // Cakupan fleksibel:
        // - Command Center -> Kantor Regional, Terminal LPG Tj. Perak, Terminal LPG MEM Gresik
        SupervisorScope::firstOrCreate(['user_id' => $cmdCenter->id, 'region_id' => $regions['WIL-KR']->id, 'site_id' => null]);
        SupervisorScope::firstOrCreate(['user_id' => $cmdCenter->id, 'region_id' => $regions['WIL-TLPG-PRK']->id, 'site_id' => null]);
        SupervisorScope::firstOrCreate(['user_id' => $cmdCenter->id, 'region_id' => $regions['WIL-TLPG-GRS']->id, 'site_id' => null]);
        // - Control Room -> Site Terminal LPG Tj. Perak
        SupervisorScope::firstOrCreate(['user_id' => $ctrlRoom->id, 'region_id' => null, 'site_id' => $sites['SITE-TLPG-PRK']->id]);

        // 6. Helper pembuatan karyawan contoh
        $createEmployee = function (array $attrs, ?array $placement = null) use ($admin): Employee {
            $emp = Employee::firstOrCreate(
                ['employee_number' => $attrs['employee_number']],
                $attrs,
            );

            if (! $emp->contracts()->exists()) {
                EmployeeContract::create([
                    'employee_id' => $emp->id,
                    'contract_type' => $emp->contract_type,
                    'contract_number' => 'KTR/'.$emp->employee_number.'/01',
                    'start_date' => $emp->contract_start_date,
                    'end_date' => $emp->contract_end_date,
                    'notes' => '[CONTOH] Kontrak awal',
                    'is_active' => true,
                    'created_by' => $admin->id,
                ]);
            }

            if ($placement !== null && ! $emp->placements()->exists()) {
                EmployeePlacement::create([
                    'employee_id' => $emp->id,
                    'office_id' => $placement['office_id'],
                    'region_id' => $placement['region_id'],
                    'site_id' => $placement['site_id'] ?? null,
                    'department_id' => $emp->department_id,
                    'position_id' => $emp->position_id,
                    'direct_supervisor_id' => $emp->direct_supervisor_id,
                    'start_date' => $placement['start_date'] ?? $emp->join_date,
                    'end_date' => null,
                    'is_active' => true,
                    'change_type' => PlacementChangeType::AWAL,
                    'reason' => '[CONTOH] Penempatan awal',
                    'created_by' => $admin->id,
                ]);
            }

            return $emp;
        };

        $empMgr = $createEmployee([
            'employee_number' => 'EMP-0001',
            'full_name' => 'Raka Mahendra',
            'email' => 'raka.mahendra@contoh.internal',
            'phone' => '081200000001',
            'birth_date' => '1986-04-12',
            'address' => 'Surabaya',
            'join_date' => '2021-01-10',
            'status' => EmployeeStatus::AKTIF,
            'contract_type' => ContractType::PKWTT,
            'contract_start_date' => '2021-01-10',
            'contract_end_date' => null,
            'department_id' => $deptOps->id,
            'position_id' => $posMgr->id,
            'nik_ktp' => '3578000000000001',
            'npwp' => '01.234.567.8-001.000',
            'bpjs_number' => '0001112223331',
            'bank_name' => 'BCA',
            'bank_account_name' => 'Raka Mahendra',
            'bank_account_number' => '1234560001',
        ], ['office_id' => $officeReg->id, 'region_id' => $regions['WIL-KR']->id, 'site_id' => null]);

        $empHr = $createEmployee([
            'employee_number' => 'EMP-0002',
            'full_name' => 'Sari Wijaya',
            'email' => 'hr@contoh.internal',
            'phone' => '081200000002',
            'birth_date' => '1990-08-21',
            'address' => 'Surabaya',
            'join_date' => '2022-03-01',
            'status' => EmployeeStatus::AKTIF,
            'contract_type' => ContractType::PKWTT,
            'contract_start_date' => '2022-03-01',
            'contract_end_date' => null,
            'department_id' => $deptHr->id,
            'position_id' => $posHr->id,
            'direct_supervisor_id' => $empMgr->id,
            'nik_ktp' => '3578000000000002',
            'npwp' => '01.234.567.8-002.000',
            'bpjs_number' => '0001112223332',
            'bank_name' => 'Mandiri',
            'bank_account_name' => 'Sari Wijaya',
            'bank_account_number' => '1234560002',
        ], ['office_id' => $officeReg->id, 'region_id' => $regions['WIL-KR']->id, 'site_id' => null]);

        $createEmployee([
            'employee_number' => 'EMP-0003',
            'full_name' => 'Hendra Kusuma',
            'email' => 'finance@contoh.internal',
            'phone' => '081200000003',
            'birth_date' => '1991-11-05',
            'address' => 'Surabaya Timur',
            'join_date' => '2023-02-15',
            'status' => EmployeeStatus::AKTIF,
            'contract_type' => ContractType::PKWTT,
            'contract_start_date' => '2023-02-15',
            'contract_end_date' => null,
            'department_id' => $deptFin->id,
            'position_id' => $posFin->id,
            'direct_supervisor_id' => $empMgr->id,
            'nik_ktp' => '3578000000000003',
            'npwp' => '01.234.567.8-003.000',
            'bpjs_number' => '0001112223333',
            'bank_name' => 'BCA',
            'bank_account_name' => 'Hendra Kusuma',
            'bank_account_number' => '1234560003',
        ], ['office_id' => $officeReg->id, 'region_id' => $regions['WIL-KR']->id, 'site_id' => null]);

        $empCmd = $createEmployee([
            'employee_number' => 'EMP-0004',
            'full_name' => 'Budi Santoso',
            'email' => 'command.center@contoh.internal',
            'phone' => '081200000004',
            'birth_date' => '1988-02-14',
            'address' => 'Surabaya Utara',
            'join_date' => '2022-05-10',
            'status' => EmployeeStatus::AKTIF,
            'contract_type' => ContractType::PKWTT,
            'contract_start_date' => '2022-05-10',
            'contract_end_date' => null,
            'department_id' => $deptOps->id,
            'position_id' => $posCc->id,
            'direct_supervisor_id' => $empMgr->id,
            'nik_ktp' => '3578000000000004',
            'npwp' => '01.234.567.8-004.000',
            'bpjs_number' => '0001112223334',
            'bank_name' => 'BRI',
            'bank_account_name' => 'Budi Santoso',
            'bank_account_number' => '1234560004',
        ], ['office_id' => $officeReg->id, 'region_id' => $regions['WIL-TLPG-PRK']->id, 'site_id' => $sites['SITE-TLPG-PRK']->id]);

        $cmdCenter->update(['employee_id' => $empCmd->id]);
        $hrUser->update(['employee_id' => $empHr->id]);

        // Teknisi Cam / GPS di Terminal LPG Tj. Perak (dengan riwayat mutasi dari Gresik -> Tj. Perak)
        $empAndi = $createEmployee([
            'employee_number' => 'EMP-0005',
            'full_name' => 'Andi Setiawan',
            'email' => 'teknisi@contoh.internal',
            'phone' => '081200000005',
            'birth_date' => '1995-07-19',
            'address' => 'Tanjung Perak, Surabaya',
            'join_date' => '2024-01-10',
            'status' => EmployeeStatus::AKTIF,
            'contract_type' => ContractType::PKWT,
            'contract_start_date' => now()->subMonths(11)->format('Y-m-d'),
            'contract_end_date' => now()->addDays(12)->format('Y-m-d'), // < 30 hari!
            'department_id' => $deptTek->id,
            'position_id' => $posTek->id,
            'direct_supervisor_id' => $empCmd->id,
            'nik_ktp' => '3578000000000005',
            'npwp' => '01.234.567.8-005.000',
            'bpjs_number' => '0001112223335',
            'bank_name' => 'BRI',
            'bank_account_name' => 'Andi Setiawan',
            'bank_account_number' => '1234560005',
        ], null);

        if (! $empAndi->placements()->exists()) {
            EmployeePlacement::create([
                'employee_id' => $empAndi->id,
                'office_id' => $officeReg->id,
                'region_id' => $regions['WIL-TLPG-GRS']->id,
                'site_id' => $sites['SITE-TLPG-GRS']->id,
                'department_id' => $deptTek->id,
                'position_id' => $posTek->id,
                'direct_supervisor_id' => $empMgr->id,
                'start_date' => '2024-01-10',
                'end_date' => '2025-06-30',
                'is_active' => false,
                'change_type' => PlacementChangeType::AWAL,
                'reason' => '[CONTOH] Penempatan awal di Terminal LPG MEM Gresik',
                'created_by' => $admin->id,
            ]);
            EmployeePlacement::create([
                'employee_id' => $empAndi->id,
                'office_id' => $officeReg->id,
                'region_id' => $regions['WIL-TLPG-PRK']->id,
                'site_id' => $sites['SITE-TLPG-PRK']->id,
                'department_id' => $deptTek->id,
                'position_id' => $posTek->id,
                'direct_supervisor_id' => $empCmd->id,
                'start_date' => '2025-07-01',
                'end_date' => null,
                'is_active' => true,
                'change_type' => PlacementChangeType::MUTASI,
                'reason' => '[CONTOH] Mutasi kebutuhan operasional Terminal LPG Tj. Perak',
                'created_by' => $hrUser->id,
            ]);
        }

        User::firstOrCreate(
            ['email' => 'teknisi@contoh.internal'],
            [
                'name' => '[CONTOH] Andi Setiawan (Teknisi Cam / GPS)',
                'password' => $pw,
                'role' => UserRole::TEKNISI_CAM_GPS,
                'employee_id' => $empAndi->id,
                'is_active' => true,
                'must_change_password' => false,
            ]
        );

        // Karyawan di Terminal LPG MEM Gresik
        $createEmployee([
            'employee_number' => 'EMP-0006',
            'full_name' => 'Fajar Nugroho',
            'email' => 'fajar.nugroho@contoh.internal',
            'phone' => '081200000006',
            'birth_date' => '1997-01-25',
            'address' => 'Gresik, Jawa Timur',
            'join_date' => '2024-06-01',
            'status' => EmployeeStatus::AKTIF,
            'contract_type' => ContractType::PKWT,
            'contract_start_date' => now()->subMonths(6)->format('Y-m-d'),
            'contract_end_date' => now()->addMonths(6)->format('Y-m-d'),
            'department_id' => $deptTek->id,
            'position_id' => $posTek->id,
            'direct_supervisor_id' => $empCmd->id,
            'nik_ktp' => '3525000000000006',
            'npwp' => '01.234.567.8-006.000',
            'bpjs_number' => '0001112223336',
            'bank_name' => 'Mandiri',
            'bank_account_name' => 'Fajar Nugroho',
            'bank_account_number' => '1234560006',
        ], ['office_id' => $officeReg->id, 'region_id' => $regions['WIL-TLPG-GRS']->id, 'site_id' => $sites['SITE-TLPG-GRS']->id]);

        // Karyawan di Terminal LPG Banyuwangi (di luar cakupan Control Room Tj. Perak)
        $createEmployee([
            'employee_number' => 'EMP-0007',
            'full_name' => 'Rina Kartika',
            'email' => 'rina.kartika@contoh.internal',
            'phone' => '081200000007',
            'birth_date' => '1994-09-10',
            'address' => 'Banyuwangi, Jawa Timur',
            'join_date' => '2023-08-01',
            'status' => EmployeeStatus::AKTIF,
            'contract_type' => ContractType::PKWT,
            'contract_start_date' => now()->subMonths(11)->format('Y-m-d'),
            'contract_end_date' => now()->addDays(24)->format('Y-m-d'), // < 30 hari!
            'department_id' => $deptOps->id,
            'position_id' => $posCr->id,
            'direct_supervisor_id' => $empMgr->id,
            'nik_ktp' => '3510000000000007',
            'npwp' => '01.234.567.8-007.000',
            'bpjs_number' => '0001112223337',
            'bank_name' => 'BCA',
            'bank_account_name' => 'Rina Kartika',
            'bank_account_number' => '1234560007',
        ], ['office_id' => $officeReg->id, 'region_id' => $regions['WIL-TLPG-BWI']->id, 'site_id' => $sites['SITE-TLPG-BWI']->id]);

        // Control Room di Terminal LPG Tj. Perak
        $empCtrl = $createEmployee([
            'employee_number' => 'EMP-0008',
            'full_name' => 'Dedi Pratama',
            'email' => 'control.room@contoh.internal',
            'phone' => '081200000008',
            'birth_date' => '1989-12-03',
            'address' => 'Pabean Cantian, Surabaya',
            'join_date' => '2021-10-01',
            'status' => EmployeeStatus::AKTIF,
            'contract_type' => ContractType::PKWTT,
            'contract_start_date' => '2021-10-01',
            'contract_end_date' => null,
            'department_id' => $deptOps->id,
            'position_id' => $posCr->id,
            'direct_supervisor_id' => $empMgr->id,
            'nik_ktp' => '3578000000000008',
            'npwp' => '01.234.567.8-008.000',
            'bpjs_number' => '0001112223338',
            'bank_name' => 'BNI',
            'bank_account_name' => 'Dedi Pratama',
            'bank_account_number' => '1234560008',
        ], ['office_id' => $officeReg->id, 'region_id' => $regions['WIL-TLPG-PRK']->id, 'site_id' => $sites['SITE-TLPG-PRK']->id]);

        $ctrlRoom->update(['employee_id' => $empCtrl->id]);

        $createEmployee([
            'employee_number' => 'EMP-0009',
            'full_name' => 'Bayu Saputra',
            'email' => 'bayu.saputra@contoh.internal',
            'phone' => '081200000009',
            'birth_date' => '1996-05-14',
            'address' => 'Krembangan, Surabaya',
            'join_date' => '2024-03-11',
            'status' => EmployeeStatus::AKTIF,
            'contract_type' => ContractType::PKWT,
            'contract_start_date' => '2024-03-11',
            'contract_end_date' => now()->addMonths(4)->format('Y-m-d'),
            'department_id' => $deptTek->id,
            'position_id' => $posTek->id,
            'direct_supervisor_id' => $empCtrl->id,
            'nik_ktp' => '3578000000000009',
            'npwp' => '01.234.567.8-009.000',
            'bpjs_number' => '0001112223339',
            'bank_name' => 'BNI',
            'bank_account_name' => 'Bayu Saputra',
            'bank_account_number' => '1234560009',
        ], ['office_id' => $officeReg->id, 'region_id' => $regions['WIL-TLPG-PRK']->id, 'site_id' => $sites['SITE-TLPG-PRK']->id]);

        // Karyawan di Integrated Terminal Manggis
        $createEmployee([
            'employee_number' => 'EMP-0010',
            'full_name' => 'Nadia Putri',
            'email' => 'nadia.putri@contoh.internal',
            'phone' => '081200000010',
            'birth_date' => '1998-03-22',
            'address' => 'Manggis, Karangasem, Bali',
            'join_date' => '2024-07-01',
            'status' => EmployeeStatus::AKTIF,
            'contract_type' => ContractType::PKWT,
            'contract_start_date' => '2024-07-01',
            'contract_end_date' => now()->addMonths(8)->format('Y-m-d'),
            'department_id' => $deptOps->id,
            'position_id' => $posCr->id,
            'direct_supervisor_id' => $empMgr->id,
            'nik_ktp' => '5107000000000010',
            'npwp' => '01.234.567.8-010.000',
            'bpjs_number' => '0001112223340',
            'bank_name' => 'BCA',
            'bank_account_name' => 'Nadia Putri',
            'bank_account_number' => '1234560010',
        ], ['office_id' => $officeReg->id, 'region_id' => $regions['WIL-IT-MGS']->id, 'site_id' => $sites['SITE-IT-MGS']->id]);

        // Karyawan di Integrated Terminal Tenau
        $createEmployee([
            'employee_number' => 'EMP-0011',
            'full_name' => 'Yusuf Rahman',
            'email' => 'yusuf.rahman@contoh.internal',
            'phone' => '081200000011',
            'birth_date' => '1992-10-30',
            'address' => 'Tenau, Kupang, NTT',
            'join_date' => '2023-11-01',
            'status' => EmployeeStatus::AKTIF,
            'contract_type' => ContractType::PKWT,
            'contract_start_date' => '2023-11-01',
            'contract_end_date' => now()->addMonths(10)->format('Y-m-d'),
            'department_id' => $deptTek->id,
            'position_id' => $posTek->id,
            'direct_supervisor_id' => $empMgr->id,
            'nik_ktp' => '5371000000000011',
            'npwp' => '01.234.567.8-011.000',
            'bpjs_number' => '0001112223341',
            'bank_name' => 'BRI',
            'bank_account_name' => 'Yusuf Rahman',
            'bank_account_number' => '1234560011',
        ], ['office_id' => $officeReg->id, 'region_id' => $regions['WIL-IT-TNU']->id, 'site_id' => $sites['SITE-IT-TNU']->id]);

        // Karyawan aktif TANPA penempatan (muncul di dashboard alert)
        $createEmployee([
            'employee_number' => 'EMP-0012',
            'full_name' => 'Tania Lestari',
            'email' => 'tania.lestari@contoh.internal',
            'phone' => '081200000012',
            'birth_date' => '1999-06-18',
            'address' => 'Maumere, NTT',
            'join_date' => now()->subDays(3)->format('Y-m-d'),
            'status' => EmployeeStatus::AKTIF,
            'contract_type' => ContractType::PKWT,
            'contract_start_date' => now()->subDays(3)->format('Y-m-d'),
            'contract_end_date' => now()->addYear()->format('Y-m-d'),
            'department_id' => $deptTek->id,
            'position_id' => $posTek->id,
            'direct_supervisor_id' => $empMgr->id,
            'nik_ktp' => '5307000000000012',
            'npwp' => '01.234.567.8-012.000',
            'bpjs_number' => '0001112223342',
            'bank_name' => 'Mandiri',
            'bank_account_name' => 'Tania Lestari',
            'bank_account_number' => '1234560012',
        ], null);

        AuditLogger::log(
            action: 'seed_initialized',
            auditable: 'System',
            description: '[CONTOH] Seed data development (10 wilayah operasional & role baru) berhasil diinisialisasi.',
            actor: $admin,
        );
    }
}
