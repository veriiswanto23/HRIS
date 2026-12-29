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
 * Dilarang dijalankan di produksi. Semua data diberi label jelas [CONTOH].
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

        // 1. Kantor (2 kantor sesuai konteks PDF)
        $officeJkt = Office::firstOrCreate(
            ['code' => 'KTR-JKT'],
            [
                'name' => '[CONTOH] Kantor Pusat Jakarta',
                'address' => 'Jl. Jenderal Sudirman No. 10, Jakarta Pusat',
                'phone' => '021-5550101',
                'is_active' => true,
            ]
        );

        $officeSby = Office::firstOrCreate(
            ['code' => 'KTR-SBY'],
            [
                'name' => '[CONTOH] Kantor Cabang Surabaya',
                'address' => 'Jl. Basuki Rahmat No. 88, Surabaya',
                'phone' => '031-5550202',
                'is_active' => true,
            ]
        );

        // 2. Wilayah (terhubung ke 1 kantor)
        $regJabo = Region::firstOrCreate(
            ['code' => 'WIL-JABO'],
            ['office_id' => $officeJkt->id, 'name' => '[CONTOH] Jabodetabek & Banten', 'description' => 'Wilayah operasional Jakarta, Tangerang, Bekasi', 'is_active' => true]
        );
        $regJabar = Region::firstOrCreate(
            ['code' => 'WIL-JABAR'],
            ['office_id' => $officeJkt->id, 'name' => '[CONTOH] Jawa Barat', 'description' => 'Wilayah operasional Bandung dan sekitarnya', 'is_active' => true]
        );
        $regJatim = Region::firstOrCreate(
            ['code' => 'WIL-JATIM'],
            ['office_id' => $officeSby->id, 'name' => '[CONTOH] Jawa Timur', 'description' => 'Wilayah operasional Surabaya dan Malang', 'is_active' => true]
        );
        $regKalteng = Region::firstOrCreate(
            ['code' => 'WIL-KALTENG'],
            ['office_id' => $officeSby->id, 'name' => '[CONTOH] Kalimantan Tengah', 'description' => 'Wilayah proyek Palangka Raya', 'is_active' => true]
        );

        // 3. Departemen & Jabatan
        $deptOps = Department::firstOrCreate(['code' => 'OPS'], ['name' => '[CONTOH] Operasional Lapangan', 'description' => 'Unit kerja site dan proyek daerah']);
        $deptHr = Department::firstOrCreate(['code' => 'HR'], ['name' => '[CONTOH] SDM & Umum', 'description' => 'Pengelolaan karyawan dan administrasi']);
        $deptFin = Department::firstOrCreate(['code' => 'FIN'], ['name' => '[CONTOH] Keuangan', 'description' => 'Pengelolaan anggaran dan pembayaran']);
        $deptLog = Department::firstOrCreate(['code' => 'LOG'], ['name' => '[CONTOH] Logistik & Gudang', 'description' => 'Distribusi dan inventori site']);

        $posMgr = Position::firstOrCreate(['code' => 'MGR'], ['department_id' => $deptOps->id, 'name' => 'Manajer Operasional', 'level' => 2]);
        $posHr = Position::firstOrCreate(['code' => 'HR-MGR'], ['department_id' => $deptHr->id, 'name' => 'Manajer HR', 'level' => 2]);
        $posFin = Position::firstOrCreate(['code' => 'FIN-STF'], ['department_id' => $deptFin->id, 'name' => 'Staf Finance', 'level' => 4]);
        $posSpv = Position::firstOrCreate(['code' => 'SPV'], ['department_id' => $deptOps->id, 'name' => 'Supervisor Site', 'level' => 3]);
        $posAdm = Position::firstOrCreate(['code' => 'ADM-SITE'], ['department_id' => $deptOps->id, 'name' => 'Admin Site', 'level' => 5]);
        $posTek = Position::firstOrCreate(['code' => 'TEK'], ['department_id' => $deptOps->id, 'name' => 'Teknisi Lapangan', 'level' => 5]);
        $posGdg = Position::firstOrCreate(['code' => 'GDG'], ['department_id' => $deptLog->id, 'name' => 'Petugas Gudang', 'level' => 5]);

        // 4. Akun-akun role development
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
        $spvJabo = User::firstOrCreate(
            ['email' => 'spv.jabodetabek@contoh.internal'],
            ['name' => '[CONTOH] Budi Santoso (SPV Wilayah Jabodetabek)', 'password' => $pw, 'role' => UserRole::SUPERVISOR, 'is_active' => true, 'must_change_password' => false]
        );
        $spvPerak = User::firstOrCreate(
            ['email' => 'spv.perak@contoh.internal'],
            ['name' => '[CONTOH] Dedi Pratama (SPV Site Perak)', 'password' => $pw, 'role' => UserRole::SUPERVISOR, 'is_active' => true, 'must_change_password' => false]
        );

        // 5. Site (dengan koordinat GPS & radius absensi)
        $sitePriok = Site::firstOrCreate(
            ['code' => 'SITE-JKT01'],
            ['region_id' => $regJabo->id, 'name' => '[CONTOH] Site Logistik Tanjung Priok', 'address' => 'Jl. Raya Pelabuhan No. 45, Jakarta Utara', 'latitude' => -6.1025000, 'longitude' => 106.8832000, 'attendance_radius_meters' => 150, 'supervisor_user_id' => $spvJabo->id]
        );
        $siteCikupa = Site::firstOrCreate(
            ['code' => 'SITE-TGR01'],
            ['region_id' => $regJabo->id, 'name' => '[CONTOH] Site Gudang Cikupa', 'address' => 'Kawasan Industri Cikupa Mas Blok B-7, Tangerang', 'latitude' => -6.2249000, 'longitude' => 106.5162000, 'attendance_radius_meters' => 200, 'supervisor_user_id' => $spvJabo->id]
        );
        $siteGedebage = Site::firstOrCreate(
            ['code' => 'SITE-BDG01'],
            ['region_id' => $regJabar->id, 'name' => '[CONTOH] Site Operasional Gedebage', 'address' => 'Jl. Soekarno-Hatta No. 782, Bandung', 'latitude' => -6.9428000, 'longitude' => 107.6941000, 'attendance_radius_meters' => 150, 'supervisor_user_id' => null]
        );
        $sitePerak = Site::firstOrCreate(
            ['code' => 'SITE-SBY01'],
            ['region_id' => $regJatim->id, 'name' => '[CONTOH] Site Pelabuhan Perak', 'address' => 'Jl. Perak Timur No. 112, Surabaya', 'latitude' => -7.2041000, 'longitude' => 112.7347000, 'attendance_radius_meters' => 180, 'supervisor_user_id' => $spvPerak->id]
        );
        $siteMalang = Site::firstOrCreate(
            ['code' => 'SITE-MLG01'],
            ['region_id' => $regJatim->id, 'name' => '[CONTOH] Site Distribusi Malang', 'address' => 'Jl. Raya Singosari No. 23, Malang', 'latitude' => -7.8935000, 'longitude' => 112.6657000, 'attendance_radius_meters' => 120, 'supervisor_user_id' => null]
        );
        $sitePalangka = Site::firstOrCreate(
            ['code' => 'SITE-PLK01'],
            ['region_id' => $regKalteng->id, 'name' => '[CONTOH] Site Proyek Palangka Raya', 'address' => 'Jl. Tjilik Riwut Km 8, Palangka Raya', 'latitude' => -2.1896000, 'longitude' => 113.8968000, 'attendance_radius_meters' => 250, 'supervisor_user_id' => null]
        );

        // Cakupan fleksibel Supervisor:
        // - Budi -> seluruh Wilayah Jabodetabek & Banten
        SupervisorScope::firstOrCreate(['user_id' => $spvJabo->id, 'region_id' => $regJabo->id, 'site_id' => null]);
        // - Dedi -> hanya Site Pelabuhan Perak
        SupervisorScope::firstOrCreate(['user_id' => $spvPerak->id, 'region_id' => null, 'site_id' => $sitePerak->id]);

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

        // Karyawan Kantor Pusat Jakarta (site_id nullable!)
        $empMgr = $createEmployee([
            'employee_number' => 'EMP-0001',
            'full_name' => 'Raka Mahendra',
            'email' => 'raka.mahendra@contoh.internal',
            'phone' => '081200000001',
            'birth_date' => '1986-04-12',
            'address' => 'Jakarta Selatan',
            'join_date' => '2021-01-10',
            'status' => EmployeeStatus::AKTIF,
            'contract_type' => ContractType::PKWTT,
            'contract_start_date' => '2021-01-10',
            'contract_end_date' => null,
            'department_id' => $deptOps->id,
            'position_id' => $posMgr->id,
            'nik_ktp' => '3174000000000001',
            'npwp' => '01.234.567.8-001.000',
            'bpjs_number' => '0001112223331',
            'bank_name' => 'BCA',
            'bank_account_name' => 'Raka Mahendra',
            'bank_account_number' => '1234560001',
        ], ['office_id' => $officeJkt->id, 'region_id' => $regJabo->id, 'site_id' => null]);

        $createEmployee([
            'employee_number' => 'EMP-0002',
            'full_name' => 'Sari Wijaya',
            'email' => 'hr@contoh.internal',
            'phone' => '081200000002',
            'birth_date' => '1990-08-21',
            'address' => 'Jakarta Pusat',
            'join_date' => '2022-03-01',
            'status' => EmployeeStatus::AKTIF,
            'contract_type' => ContractType::PKWTT,
            'contract_start_date' => '2022-03-01',
            'contract_end_date' => null,
            'department_id' => $deptHr->id,
            'position_id' => $posHr->id,
            'direct_supervisor_id' => $empMgr->id,
            'nik_ktp' => '3171000000000002',
            'npwp' => '01.234.567.8-002.000',
            'bpjs_number' => '0001112223332',
            'bank_name' => 'Mandiri',
            'bank_account_name' => 'Sari Wijaya',
            'bank_account_number' => '1234560002',
        ], ['office_id' => $officeJkt->id, 'region_id' => $regJabo->id, 'site_id' => null]);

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
        ], ['office_id' => $officeSby->id, 'region_id' => $regJatim->id, 'site_id' => null]);

        $empSpvJabo = $createEmployee([
            'employee_number' => 'EMP-0004',
            'full_name' => 'Budi Santoso',
            'email' => 'spv.jabodetabek@contoh.internal',
            'phone' => '081200000004',
            'birth_date' => '1988-02-14',
            'address' => 'Jakarta Utara',
            'join_date' => '2022-05-10',
            'status' => EmployeeStatus::AKTIF,
            'contract_type' => ContractType::PKWTT,
            'contract_start_date' => '2022-05-10',
            'contract_end_date' => null,
            'department_id' => $deptOps->id,
            'position_id' => $posSpv->id,
            'direct_supervisor_id' => $empMgr->id,
            'nik_ktp' => '3172000000000004',
            'npwp' => '01.234.567.8-004.000',
            'bpjs_number' => '0001112223334',
            'bank_name' => 'BRI',
            'bank_account_name' => 'Budi Santoso',
            'bank_account_number' => '1234560004',
        ], ['office_id' => $officeJkt->id, 'region_id' => $regJabo->id, 'site_id' => $sitePriok->id]);

        $spvJabo->update(['employee_id' => $empSpvJabo->id]);
        $hrUser->update(['employee_id' => Employee::where('employee_number', 'EMP-0002')->value('id')]);

        // Karyawan di Wilayah Jabodetabek (dengan riwayat mutasi dari Bandung -> Tanjung Priok!)
        $empAndi = $createEmployee([
            'employee_number' => 'EMP-0005',
            'full_name' => 'Andi Setiawan',
            'email' => 'karyawan@contoh.internal',
            'phone' => '081200000005',
            'birth_date' => '1995-07-19',
            'address' => 'Koja, Jakarta Utara',
            'join_date' => '2024-01-10',
            'status' => EmployeeStatus::AKTIF,
            'contract_type' => ContractType::PKWT,
            'contract_start_date' => now()->subMonths(11)->format('Y-m-d'),
            'contract_end_date' => now()->addDays(12)->format('Y-m-d'), // < 30 hari!
            'department_id' => $deptOps->id,
            'position_id' => $posTek->id,
            'direct_supervisor_id' => $empSpvJabo->id,
            'nik_ktp' => '3172000000000005',
            'npwp' => '01.234.567.8-005.000',
            'bpjs_number' => '0001112223335',
            'bank_name' => 'BRI',
            'bank_account_name' => 'Andi Setiawan',
            'bank_account_number' => '1234560005',
        ], null);

        if (! $empAndi->placements()->exists()) {
            // Riwayat lama (sudah ditutup)
            EmployeePlacement::create([
                'employee_id' => $empAndi->id,
                'office_id' => $officeJkt->id,
                'region_id' => $regJabar->id,
                'site_id' => $siteGedebage->id,
                'department_id' => $deptOps->id,
                'position_id' => $posTek->id,
                'direct_supervisor_id' => $empMgr->id,
                'start_date' => '2024-01-10',
                'end_date' => '2025-06-30',
                'is_active' => false,
                'change_type' => PlacementChangeType::AWAL,
                'reason' => '[CONTOH] Penempatan awal di Site Gedebage',
                'created_by' => $admin->id,
            ]);
            // Penempatan aktif sekarang
            EmployeePlacement::create([
                'employee_id' => $empAndi->id,
                'office_id' => $officeJkt->id,
                'region_id' => $regJabo->id,
                'site_id' => $sitePriok->id,
                'department_id' => $deptOps->id,
                'position_id' => $posTek->id,
                'direct_supervisor_id' => $empSpvJabo->id,
                'start_date' => '2025-07-01',
                'end_date' => null,
                'is_active' => true,
                'change_type' => PlacementChangeType::MUTASI,
                'reason' => '[CONTOH] Mutasi kebutuhan operasional Tanjung Priok',
                'created_by' => $hrUser->id,
            ]);
        }

        User::firstOrCreate(
            ['email' => 'karyawan@contoh.internal'],
            [
                'name' => '[CONTOH] Andi Setiawan (Karyawan)',
                'password' => $pw,
                'role' => UserRole::KARYAWAN,
                'employee_id' => $empAndi->id,
                'is_active' => true,
                'must_change_password' => false,
            ]
        );

        // Karyawan di Site Cikupa (Jabodetabek)
        $createEmployee([
            'employee_number' => 'EMP-0006',
            'full_name' => 'Fajar Nugroho',
            'email' => 'fajar.nugroho@contoh.internal',
            'phone' => '081200000006',
            'birth_date' => '1997-01-25',
            'address' => 'Cikupa, Tangerang',
            'join_date' => '2024-06-01',
            'status' => EmployeeStatus::AKTIF,
            'contract_type' => ContractType::PKWT,
            'contract_start_date' => now()->subMonths(6)->format('Y-m-d'),
            'contract_end_date' => now()->addMonths(6)->format('Y-m-d'),
            'department_id' => $deptLog->id,
            'position_id' => $posGdg->id,
            'direct_supervisor_id' => $empSpvJabo->id,
            'nik_ktp' => '3603000000000006',
            'npwp' => '01.234.567.8-006.000',
            'bpjs_number' => '0001112223336',
            'bank_name' => 'Mandiri',
            'bank_account_name' => 'Fajar Nugroho',
            'bank_account_number' => '1234560006',
        ], ['office_id' => $officeJkt->id, 'region_id' => $regJabo->id, 'site_id' => $siteCikupa->id]);

        // Karyawan di Jawa Barat (di luar wilayah Supervisor Jabodetabek!)
        $createEmployee([
            'employee_number' => 'EMP-0007',
            'full_name' => 'Rina Kartika',
            'email' => 'rina.kartika@contoh.internal',
            'phone' => '081200000007',
            'birth_date' => '1994-09-10',
            'address' => 'Gedebage, Bandung',
            'join_date' => '2023-08-01',
            'status' => EmployeeStatus::AKTIF,
            'contract_type' => ContractType::PKWT,
            'contract_start_date' => now()->subMonths(11)->format('Y-m-d'),
            'contract_end_date' => now()->addDays(24)->format('Y-m-d'), // < 30 hari!
            'department_id' => $deptOps->id,
            'position_id' => $posAdm->id,
            'direct_supervisor_id' => $empMgr->id,
            'nik_ktp' => '3273000000000007',
            'npwp' => '01.234.567.8-007.000',
            'bpjs_number' => '0001112223337',
            'bank_name' => 'BCA',
            'bank_account_name' => 'Rina Kartika',
            'bank_account_number' => '1234560007',
        ], ['office_id' => $officeJkt->id, 'region_id' => $regJabar->id, 'site_id' => $siteGedebage->id]);

        // Karyawan di Jawa Timur - Site Perak (cakupan Dedi)
        $empSpvPerak = $createEmployee([
            'employee_number' => 'EMP-0008',
            'full_name' => 'Dedi Pratama',
            'email' => 'spv.perak@contoh.internal',
            'phone' => '081200000008',
            'birth_date' => '1989-12-03',
            'address' => 'Pabean Cantian, Surabaya',
            'join_date' => '2021-10-01',
            'status' => EmployeeStatus::AKTIF,
            'contract_type' => ContractType::PKWTT,
            'contract_start_date' => '2021-10-01',
            'contract_end_date' => null,
            'department_id' => $deptOps->id,
            'position_id' => $posSpv->id,
            'direct_supervisor_id' => $empMgr->id,
            'nik_ktp' => '3578000000000008',
            'npwp' => '01.234.567.8-008.000',
            'bpjs_number' => '0001112223338',
            'bank_name' => 'BNI',
            'bank_account_name' => 'Dedi Pratama',
            'bank_account_number' => '1234560008',
        ], ['office_id' => $officeSby->id, 'region_id' => $regJatim->id, 'site_id' => $sitePerak->id]);

        $spvPerak->update(['employee_id' => $empSpvPerak->id]);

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
            'department_id' => $deptOps->id,
            'position_id' => $posTek->id,
            'direct_supervisor_id' => $empSpvPerak->id,
            'nik_ktp' => '3578000000000009',
            'npwp' => '01.234.567.8-009.000',
            'bpjs_number' => '0001112223339',
            'bank_name' => 'BNI',
            'bank_account_name' => 'Bayu Saputra',
            'bank_account_number' => '1234560009',
        ], ['office_id' => $officeSby->id, 'region_id' => $regJatim->id, 'site_id' => $sitePerak->id]);

        // Karyawan di Site Malang (Wilayah sama, tapi di luar Site Perak!)
        $createEmployee([
            'employee_number' => 'EMP-0010',
            'full_name' => 'Nadia Putri',
            'email' => 'nadia.putri@contoh.internal',
            'phone' => '081200000010',
            'birth_date' => '1998-03-22',
            'address' => 'Singosari, Malang',
            'join_date' => '2024-07-01',
            'status' => EmployeeStatus::AKTIF,
            'contract_type' => ContractType::PKWT,
            'contract_start_date' => '2024-07-01',
            'contract_end_date' => now()->addMonths(8)->format('Y-m-d'),
            'department_id' => $deptOps->id,
            'position_id' => $posAdm->id,
            'direct_supervisor_id' => $empMgr->id,
            'nik_ktp' => '3507000000000010',
            'npwp' => '01.234.567.8-010.000',
            'bpjs_number' => '0001112223340',
            'bank_name' => 'BCA',
            'bank_account_name' => 'Nadia Putri',
            'bank_account_number' => '1234560010',
        ], ['office_id' => $officeSby->id, 'region_id' => $regJatim->id, 'site_id' => $siteMalang->id]);

        // Karyawan di Kalimantan Tengah
        $createEmployee([
            'employee_number' => 'EMP-0011',
            'full_name' => 'Yusuf Rahman',
            'email' => 'yusuf.rahman@contoh.internal',
            'phone' => '081200000011',
            'birth_date' => '1992-10-30',
            'address' => 'Jekan Raya, Palangka Raya',
            'join_date' => '2023-11-01',
            'status' => EmployeeStatus::AKTIF,
            'contract_type' => ContractType::PKWT,
            'contract_start_date' => '2023-11-01',
            'contract_end_date' => now()->addMonths(10)->format('Y-m-d'),
            'department_id' => $deptOps->id,
            'position_id' => $posTek->id,
            'direct_supervisor_id' => $empMgr->id,
            'nik_ktp' => '6271000000000011',
            'npwp' => '01.234.567.8-011.000',
            'bpjs_number' => '0001112223341',
            'bank_name' => 'BRI',
            'bank_account_name' => 'Yusuf Rahman',
            'bank_account_number' => '1234560011',
        ], ['office_id' => $officeSby->id, 'region_id' => $regKalteng->id, 'site_id' => $sitePalangka->id]);

        // Karyawan aktif TANPA penempatan (muncul di dashboard alert)
        $createEmployee([
            'employee_number' => 'EMP-0012',
            'full_name' => 'Tania Lestari',
            'email' => 'tania.lestari@contoh.internal',
            'phone' => '081200000012',
            'birth_date' => '1999-06-18',
            'address' => 'Bekasi Barat',
            'join_date' => now()->subDays(3)->format('Y-m-d'),
            'status' => EmployeeStatus::AKTIF,
            'contract_type' => ContractType::PKWT,
            'contract_start_date' => now()->subDays(3)->format('Y-m-d'),
            'contract_end_date' => now()->addYear()->format('Y-m-d'),
            'department_id' => $deptLog->id,
            'position_id' => $posGdg->id,
            'direct_supervisor_id' => $empMgr->id,
            'nik_ktp' => '3275000000000012',
            'npwp' => '01.234.567.8-012.000',
            'bpjs_number' => '0001112223342',
            'bank_name' => 'Mandiri',
            'bank_account_name' => 'Tania Lestari',
            'bank_account_number' => '1234560012',
        ], null);

        AuditLogger::log(
            action: 'seed_initialized',
            auditable: 'System',
            description: '[CONTOH] Seed data development Tahap 1 berhasil diinisialisasi.',
            actor: $admin,
        );
    }
}
