<?php

namespace Database\Seeders;

use App\Enums\ContractType;
use App\Enums\EmployeeStatus;
use App\Enums\PlacementChangeType;
use App\Models\Department;
use App\Models\Employee;
use App\Models\EmployeeContract;
use App\Models\EmployeePlacement;
use App\Models\Office;
use App\Models\Position;
use App\Models\Region;
use App\Models\Roster;
use App\Models\Shift;
use App\Models\Site;
use App\Models\User;
use Illuminate\Database\Seeder;

/**
 * Seeder jadwal roster aktual Januari 2027 (1–31 Jan 2027) dari 4 PDF roster terminal:
 * - Terminal LPG Manggis (4 orang, shift P 05:00-13:00 / S 11:00-19:00)
 * - Terminal LPG Banyuwangi (4 orang, shift P 07:00-15:00 / S 11:00-19:00)
 * - Terminal LPG MEM Gresik (8 orang, shift P 06:00-14:00 / S 14:00-22:00 / M 22:00-06:00)
 * - Terminal LPG Tj. Perak (6 orang, shift S1 05:00-13:00 / S2 13:00-21:00; SD 02:00-10:00 tersedia)
 *
 * Bersifat idempoten (aman dijalankan berulang kali tanpa menduplikasi data).
 */
class Jan2027RosterSeeder extends Seeder
{
    public function run(): void
    {
        $adminId = User::where('role', 'super_admin')->value('id');

        // Pastikan master minimal tersedia (aman untuk record yang pernah di-soft-delete!)
        $office = Office::withTrashed()->where('code', 'KTR-REG')->first();
        if ($office) {
            if ($office->trashed()) {
                $office->restore();
            }
            if (! $office->is_active) {
                $office->update(['is_active' => true]);
            }
        } else {
            $office = Office::orderBy('id')->first() ?? Office::create([
                'code' => 'KTR-REG',
                'name' => 'Kantor Regional',
                'address' => 'Surabaya, Jawa Timur',
                'is_active' => true,
            ]);
        }

        $regionDefs = [
            'WIL-TLPG-MGS' => ['name' => 'Terminal LPG Manggis', 'desc' => 'Terminal LPG Manggis, Karangasem, Bali'],
            'WIL-TLPG-BWI' => ['name' => 'Terminal LPG Banyuwangi', 'desc' => 'Terminal LPG Banyuwangi, Jawa Timur'],
            'WIL-TLPG-GRS' => ['name' => 'Terminal LPG MEM Gresik', 'desc' => 'Terminal LPG MEM Gresik, Jawa Timur'],
            'WIL-TLPG-PRK' => ['name' => 'Terminal LPG Tj. Perak', 'desc' => 'Terminal LPG Tanjung Perak, Surabaya'],
        ];
        $regions = [];
        foreach ($regionDefs as $code => $def) {
            $reg = Region::withTrashed()->where('code', $code)->first();
            if ($reg) {
                if ($reg->trashed()) {
                    $reg->restore();
                }
                if (! $reg->is_active) {
                    $reg->update(['is_active' => true]);
                }
            } else {
                $reg = Region::create([
                    'code' => $code,
                    'office_id' => $office->id,
                    'name' => $def['name'],
                    'description' => $def['desc'],
                    'is_active' => true,
                ]);
            }
            $regions[$code] = $reg;
        }

        $siteDefs = [
            'SITE-TLPG-MGS' => ['region' => 'WIL-TLPG-MGS', 'name' => 'Site Terminal LPG Manggis', 'address' => 'Manggis, Karangasem, Bali', 'lat' => -8.5042000, 'lng' => 115.5150000, 'radius' => 200],
            'SITE-TLPG-BWI' => ['region' => 'WIL-TLPG-BWI', 'name' => 'Site Terminal LPG Banyuwangi', 'address' => 'Banyuwangi, Jawa Timur', 'lat' => -8.2192335, 'lng' => 114.3692267, 'radius' => 200],
            'SITE-TLPG-GRS' => ['region' => 'WIL-TLPG-GRS', 'name' => 'Site Terminal LPG MEM Gresik', 'address' => 'Kawasan Industri Gresik, Jawa Timur', 'lat' => -7.1566500, 'lng' => 112.6555000, 'radius' => 200],
            'SITE-TLPG-PRK' => ['region' => 'WIL-TLPG-PRK', 'name' => 'Site Terminal LPG Tj. Perak', 'address' => 'Kawasan Pelabuhan Tanjung Perak, Surabaya', 'lat' => -7.2041000, 'lng' => 112.7347000, 'radius' => 200],
        ];
        $sites = [];
        foreach ($siteDefs as $code => $s) {
            $site = Site::withTrashed()->where('code', $code)->first();
            if ($site) {
                if ($site->trashed()) {
                    $site->restore();
                }
                $updates = [];
                if ($site->schedule_type !== 'shift') {
                    $updates['schedule_type'] = 'shift';
                }
                if (! $site->is_active) {
                    $updates['is_active'] = true;
                }
                if (! empty($updates)) {
                    $site->update($updates);
                }
            } else {
                $site = Site::create([
                    'code' => $code,
                    'region_id' => $regions[$s['region']]->id,
                    'name' => $s['name'],
                    'address' => $s['address'],
                    'latitude' => $s['lat'],
                    'longitude' => $s['lng'],
                    'attendance_radius_meters' => $s['radius'],
                    'schedule_type' => 'shift',
                    'is_active' => true,
                ]);
            }
            $site->loadMissing('region');
            $sites[$code] = $site;
        }

        $deptOps = Department::withTrashed()->where('code', 'OPS')->first()
            ?? Department::create(['code' => 'OPS', 'name' => 'Operasional Terminal', 'description' => 'Monitoring & dukungan operasional lokasi terminal']);
        if ($deptOps->trashed()) {
            $deptOps->restore();
        }
        $deptTek = Department::withTrashed()->where('code', 'TEK')->first()
            ?? Department::create(['code' => 'TEK', 'name' => 'Teknik Cam / GPS', 'description' => 'Pemeliharaan perangkat kamera & GPS lapangan']);
        if ($deptTek->trashed()) {
            $deptTek->restore();
        }
        $depts = ['OPS' => $deptOps, 'TEK' => $deptTek];

        $posCr = Position::withTrashed()->where('code', 'CTRL-RM')->first()
            ?? Position::create(['code' => 'CTRL-RM', 'department_id' => $deptOps->id, 'name' => 'Control Room', 'level' => 4]);
        if ($posCr->trashed()) {
            $posCr->restore();
        }
        $posTek = Position::withTrashed()->where('code', 'TEK-CG')->first()
            ?? Position::create(['code' => 'TEK-CG', 'department_id' => $deptTek->id, 'name' => 'Teknisi Cam / GPS', 'level' => 5]);
        if ($posTek->trashed()) {
            $posTek->restore();
        }
        $positions = ['CTRL-RM' => $posCr, 'TEK-CG' => $posTek];

        // Pastikan Master Shift ke-4 terminal tersedia
        $shiftDefs = [
            ['site' => 'SITE-TLPG-MGS', 'code' => 'P', 'name' => 'Shift Pagi (Manggis)', 'start' => '05:00:00', 'end' => '13:00:00', 'overnight' => false],
            ['site' => 'SITE-TLPG-MGS', 'code' => 'S', 'name' => 'Shift Sore (Manggis)', 'start' => '11:00:00', 'end' => '19:00:00', 'overnight' => false],
            ['site' => 'SITE-TLPG-BWI', 'code' => 'P', 'name' => 'Shift Pagi (Banyuwangi)', 'start' => '07:00:00', 'end' => '15:00:00', 'overnight' => false],
            ['site' => 'SITE-TLPG-BWI', 'code' => 'S', 'name' => 'Shift Sore (Banyuwangi)', 'start' => '11:00:00', 'end' => '19:00:00', 'overnight' => false],
            ['site' => 'SITE-TLPG-GRS', 'code' => 'P', 'name' => 'Shift 1 Pagi (Gresik)', 'start' => '06:00:00', 'end' => '14:00:00', 'overnight' => false],
            ['site' => 'SITE-TLPG-GRS', 'code' => 'S', 'name' => 'Shift 2 Siang (Gresik)', 'start' => '14:00:00', 'end' => '22:00:00', 'overnight' => false],
            ['site' => 'SITE-TLPG-GRS', 'code' => 'M', 'name' => 'Shift 3 Malam (Gresik)', 'start' => '22:00:00', 'end' => '06:00:00', 'overnight' => true],
            ['site' => 'SITE-TLPG-PRK', 'code' => 'SD', 'name' => 'Shift Dini Hari (Perak)', 'start' => '02:00:00', 'end' => '10:00:00', 'overnight' => false],
            ['site' => 'SITE-TLPG-PRK', 'code' => 'S1', 'name' => 'Shift 1 Pagi (Perak)', 'start' => '05:00:00', 'end' => '13:00:00', 'overnight' => false],
            ['site' => 'SITE-TLPG-PRK', 'code' => 'S2', 'name' => 'Shift 2 Sore (Perak)', 'start' => '13:00:00', 'end' => '21:00:00', 'overnight' => false],
        ];
        $shifts = [];
        foreach ($shiftDefs as $sd) {
            $site = $sites[$sd['site']];
            $shift = Shift::withTrashed()->where('site_id', $site->id)->where('code', $sd['code'])->first();
            if ($shift) {
                if ($shift->trashed()) {
                    $shift->restore();
                }
                if (! $shift->is_active) {
                    $shift->update(['is_active' => true]);
                }
            } else {
                $shift = Shift::create([
                    'site_id' => $site->id,
                    'code' => $sd['code'],
                    'name' => $sd['name'],
                    'start_time' => $sd['start'],
                    'end_time' => $sd['end'],
                    'late_tolerance_minutes' => 15,
                    'is_overnight' => $sd['overnight'],
                    'working_days' => [1, 2, 3, 4, 5, 6],
                    'is_active' => true,
                ]);
            }
            $shifts[$sd['site']][$sd['code']] = $shift;
        }

        // Data karyawan & matriks jadwal 1–31 Januari 2027 sesuai 4 PDF yang diunggah
        $rosterData = [
            [
                'site_code' => 'SITE-TLPG-MGS',
                'employee_number' => 'MGS-01',
                'full_name' => 'Muhammad Akhya Fajar',
                'dept_code' => 'TEK',
                'pos_code' => 'TEK-CG',
                'note' => 'Roster Terminal LPG Manggis Januari 2027',
                'days' => ['P', 'P', 'L', 'P', 'P', 'P', 'P', 'P', 'P', 'L', 'S', 'S', 'S', 'S', 'S', 'S', 'L', 'S', 'S', 'S', 'S', 'S', 'S', 'L', 'P', 'P', 'P', 'P', 'P', 'P', 'L'],
            ],
            [
                'site_code' => 'SITE-TLPG-MGS',
                'employee_number' => 'MGS-02',
                'full_name' => 'Ghoza Himma Al Farizqi',
                'dept_code' => 'TEK',
                'pos_code' => 'TEK-CG',
                'note' => 'Roster Terminal LPG Manggis Januari 2027',
                'days' => ['S', 'S', 'L', 'S', 'S', 'S', 'S', 'S', 'S', 'L', 'P', 'P', 'P', 'P', 'P', 'P', 'L', 'P', 'P', 'P', 'P', 'P', 'P', 'L', 'S', 'S', 'S', 'S', 'S', 'S', 'L'],
            ],
            [
                'site_code' => 'SITE-TLPG-MGS',
                'employee_number' => 'MGS-03',
                'full_name' => 'Muhammad Zhulkarnaen',
                'dept_code' => 'OPS',
                'pos_code' => 'CTRL-RM',
                'note' => 'Roster Terminal LPG Manggis Januari 2027',
                'days' => ['P', 'P', 'L', 'S', 'S', 'S', 'S', 'S', 'S', 'L', 'S', 'S', 'S', 'S', 'S', 'S', 'L', 'P', 'P', 'P', 'P', 'P', 'P', 'L', 'P', 'P', 'P', 'P', 'P', 'P', 'L'],
            ],
            [
                'site_code' => 'SITE-TLPG-MGS',
                'employee_number' => 'MGS-04',
                'full_name' => 'Halimatus Sa\'diah',
                'dept_code' => 'OPS',
                'pos_code' => 'CTRL-RM',
                'note' => 'Roster Terminal LPG Manggis Januari 2027',
                'days' => ['S', 'S', 'L', 'P', 'P', 'P', 'P', 'P', 'P', 'L', 'P', 'P', 'P', 'P', 'P', 'P', 'L', 'S', 'S', 'S', 'S', 'S', 'S', 'L', 'S', 'S', 'S', 'S', 'S', 'S', 'L'],
            ],
            [
                'site_code' => 'SITE-TLPG-BWI',
                'employee_number' => 'BWI-01',
                'full_name' => 'Tri Prasetyo',
                'dept_code' => 'TEK',
                'pos_code' => 'TEK-CG',
                'note' => 'Roster Terminal LPG Banyuwangi Januari 2027',
                'days' => ['P', 'P', 'L', 'P', 'P', 'P', 'P', 'P', 'P', 'L', 'S', 'S', 'S', 'S', 'S', 'S', 'L', 'S', 'S', 'S', 'S', 'S', 'S', 'L', 'P', 'P', 'P', 'P', 'P', 'P', 'L'],
            ],
            [
                'site_code' => 'SITE-TLPG-BWI',
                'employee_number' => 'BWI-02',
                'full_name' => 'Totok Kurniawan',
                'dept_code' => 'TEK',
                'pos_code' => 'TEK-CG',
                'note' => 'Roster Terminal LPG Banyuwangi Januari 2027',
                'days' => ['S', 'S', 'L', 'S', 'S', 'S', 'S', 'S', 'S', 'L', 'P', 'P', 'P', 'P', 'P', 'P', 'L', 'P', 'P', 'P', 'P', 'P', 'P', 'L', 'S', 'S', 'S', 'S', 'S', 'S', 'L'],
            ],
            [
                'site_code' => 'SITE-TLPG-BWI',
                'employee_number' => 'BWI-03',
                'full_name' => 'Egi Pradana',
                'dept_code' => 'OPS',
                'pos_code' => 'CTRL-RM',
                'note' => 'Roster Terminal LPG Banyuwangi Januari 2027',
                'days' => ['P', 'P', 'L', 'S', 'S', 'S', 'S', 'S', 'S', 'L', 'S', 'S', 'S', 'S', 'S', 'S', 'L', 'P', 'P', 'P', 'P', 'P', 'P', 'L', 'P', 'P', 'P', 'P', 'P', 'P', 'L'],
            ],
            [
                'site_code' => 'SITE-TLPG-BWI',
                'employee_number' => 'BWI-04',
                'full_name' => 'Aris Giri Wasesa',
                'dept_code' => 'OPS',
                'pos_code' => 'CTRL-RM',
                'note' => 'Roster Terminal LPG Banyuwangi Januari 2027',
                'days' => ['S', 'S', 'L', 'P', 'P', 'P', 'P', 'P', 'P', 'L', 'P', 'P', 'P', 'P', 'P', 'P', 'L', 'S', 'S', 'S', 'S', 'S', 'S', 'L', 'S', 'S', 'S', 'S', 'S', 'S', 'L'],
            ],
            [
                'site_code' => 'SITE-TLPG-GRS',
                'employee_number' => 'GRS-01',
                'full_name' => 'Zuhair Almu Farid Badjidih',
                'dept_code' => 'TEK',
                'pos_code' => 'TEK-CG',
                'note' => 'Roster Terminal LPG MEM Gresik Januari 2027',
                'days' => ['M', 'L', 'L', 'P', 'L', 'S', 'S', 'M', 'M', 'L', 'L', 'P', 'P', 'P', 'S', 'S', 'L', 'L', 'P', 'P', 'P', 'S', 'S', 'L', 'M', 'M', 'L', 'L', 'M', 'M', 'L'],
            ],
            [
                'site_code' => 'SITE-TLPG-GRS',
                'employee_number' => 'GRS-02',
                'full_name' => 'M. Anang Ma\'ruf',
                'dept_code' => 'TEK',
                'pos_code' => 'TEK-CG',
                'note' => 'Roster Terminal LPG MEM Gresik Januari 2027',
                'days' => ['S', 'S', 'L', 'S', 'S', 'M', 'M', 'L', 'L', 'L', 'M', 'M', 'L', 'L', 'P', 'P', 'L', 'P', 'L', 'S', 'S', 'M', 'M', 'L', 'L', 'L', 'P', 'P', 'P', 'S', 'L'],
            ],
            [
                'site_code' => 'SITE-TLPG-GRS',
                'employee_number' => 'GRS-03',
                'full_name' => 'Awali Wayan Firmandiansyah',
                'dept_code' => 'TEK',
                'pos_code' => 'TEK-CG',
                'note' => 'Roster Terminal LPG MEM Gresik Januari 2027',
                'days' => ['L', 'M', 'L', 'L', 'P', 'P', 'P', 'S', 'S', 'L', 'S', 'S', 'M', 'M', 'L', 'L', 'L', 'M', 'M', 'L', 'L', 'P', 'P', 'L', 'S', 'S', 'M', 'M', 'L', 'P', 'L'],
            ],
            [
                'site_code' => 'SITE-TLPG-GRS',
                'employee_number' => 'GRS-04',
                'full_name' => 'Kresnayana',
                'dept_code' => 'TEK',
                'pos_code' => 'TEK-CG',
                'note' => 'Roster Terminal LPG MEM Gresik Januari 2027',
                'days' => ['P', 'P', 'L', 'M', 'M', 'L', 'L', 'P', 'P', 'L', 'P', 'L', 'S', 'S', 'M', 'M', 'L', 'S', 'S', 'M', 'M', 'L', 'L', 'L', 'P', 'P', 'S', 'S', 'S', 'L', 'L'],
            ],
            [
                'site_code' => 'SITE-TLPG-GRS',
                'employee_number' => 'GRS-05',
                'full_name' => 'Arinda Elisyana',
                'dept_code' => 'OPS',
                'pos_code' => 'CTRL-RM',
                'note' => 'Roster Terminal LPG MEM Gresik Januari 2027',
                'days' => ['L', 'S', 'L', 'L', 'L', 'P', 'P', 'S', 'S', 'L', 'L', 'P', 'P', 'P', 'S', 'S', 'L', 'L', 'P', 'P', 'P', 'S', 'S', 'L', 'L', 'P', 'P', 'S', 'S', 'S', 'L'],
            ],
            [
                'site_code' => 'SITE-TLPG-GRS',
                'employee_number' => 'GRS-06',
                'full_name' => 'Praba Ikti Bintoro',
                'dept_code' => 'OPS',
                'pos_code' => 'CTRL-RM',
                'note' => 'Roster Terminal LPG MEM Gresik Januari 2027',
                'days' => ['S', 'L', 'L', 'M', 'M', 'L', 'L', 'P', 'P', 'L', 'M', 'M', 'L', 'L', 'P', 'P', 'L', 'P', 'S', 'M', 'M', 'L', 'P', 'L', 'P', 'S', 'S', 'M', 'M', 'L', 'L'],
            ],
            [
                'site_code' => 'SITE-TLPG-GRS',
                'employee_number' => 'GRS-07',
                'full_name' => 'Muhammad Faiz Maulana',
                'dept_code' => 'OPS',
                'pos_code' => 'CTRL-RM',
                'note' => 'Roster Terminal LPG MEM Gresik Januari 2027',
                'days' => ['P', 'P', 'L', 'P', 'P', 'S', 'S', 'M', 'L', 'L', 'P', 'L', 'S', 'S', 'M', 'M', 'L', 'M', 'M', 'L', 'L', 'P', 'M', 'L', 'M', 'L', 'L', 'P', 'P', 'P', 'L'],
            ],
            [
                'site_code' => 'SITE-TLPG-GRS',
                'employee_number' => 'GRS-08',
                'full_name' => 'Dedi Fariz Firmansyah',
                'dept_code' => 'OPS',
                'pos_code' => 'CTRL-RM',
                'note' => 'Roster Terminal LPG MEM Gresik Januari 2027',
                'days' => ['M', 'M', 'L', 'S', 'S', 'M', 'M', 'L', 'M', 'L', 'S', 'S', 'M', 'M', 'L', 'L', 'L', 'S', 'L', 'S', 'S', 'M', 'L', 'L', 'S', 'M', 'M', 'L', 'L', 'M', 'L'],
            ],
            [
                'site_code' => 'SITE-TLPG-PRK',
                'employee_number' => 'PRK-01',
                'full_name' => 'Hadiansyah Rachmawan Putra',
                'dept_code' => 'TEK',
                'pos_code' => 'TEK-CG',
                'note' => 'Roster Terminal LPG Tj. Perak Januari 2027',
                'days' => ['S2', 'S2', 'L', 'S2', 'S2', 'L', 'S2', 'S2', 'S2', 'L', 'S1', 'L', 'S1', 'S1', 'S1', 'S1', 'L', 'S1', 'S1', 'S1', 'S1', 'S1', 'L', 'L', 'S1', 'S1', 'S2', 'S2', 'L', 'S1', 'L'],
            ],
            [
                'site_code' => 'SITE-TLPG-PRK',
                'employee_number' => 'PRK-02',
                'full_name' => 'Ajeng Amelia Veganesa',
                'dept_code' => 'TEK',
                'pos_code' => 'TEK-CG',
                'note' => 'Roster Terminal LPG Tj. Perak Januari 2027',
                'days' => ['S1', 'L', 'L', 'S1', 'S1', 'S1', 'S1', 'L', 'S1', 'L', 'L', 'S1', 'S2', 'S2', 'S2', 'S2', 'L', 'S1', 'L', 'S1', 'S2', 'S2', 'S2', 'L', 'S2', 'S2', 'L', 'S1', 'S1', 'S1', 'L'],
            ],
            [
                'site_code' => 'SITE-TLPG-PRK',
                'employee_number' => 'PRK-03',
                'full_name' => 'Moh Adam Febriansyah',
                'dept_code' => 'TEK',
                'pos_code' => 'TEK-CG',
                'note' => 'Roster Terminal LPG Tj. Perak Januari 2027',
                'days' => ['S1', 'S1', 'L', 'S1', 'S1', 'S2', 'L', 'S1', 'S1', 'L', 'S2', 'S2', 'L', 'S1', 'S1', 'S1', 'L', 'S2', 'S2', 'S2', 'L', 'S1', 'S1', 'L', 'L', 'S1', 'S1', 'S1', 'S2', 'S2', 'L'],
            ],
            [
                'site_code' => 'SITE-TLPG-PRK',
                'employee_number' => 'PRK-04',
                'full_name' => 'Winda Pratiwi Widodo',
                'dept_code' => 'OPS',
                'pos_code' => 'CTRL-RM',
                'note' => 'Roster Terminal LPG Tj. Perak Januari 2027',
                'days' => ['S1', 'S1', 'L', 'S2', 'S2', 'S2', 'S2', 'S2', 'L', 'L', 'S1', 'S1', 'S1', 'L', 'S2', 'S2', 'L', 'S2', 'S2', 'L', 'S1', 'S1', 'S1', 'L', 'S1', 'L', 'S1', 'S1', 'S1', 'S1', 'L'],
            ],
            [
                'site_code' => 'SITE-TLPG-PRK',
                'employee_number' => 'PRK-05',
                'full_name' => 'Novita Riantami',
                'dept_code' => 'OPS',
                'pos_code' => 'CTRL-RM',
                'note' => 'Roster Terminal LPG Tj. Perak Januari 2027',
                'days' => ['S2', 'S2', 'L', 'L', 'S1', 'S1', 'S1', 'S1', 'S2', 'L', 'S1', 'S1', 'S1', 'S1', 'S1', 'L', 'L', 'S1', 'S1', 'S1', 'S1', 'L', 'S2', 'L', 'S2', 'S2', 'S2', 'L', 'S1', 'S2', 'L'],
            ],
            [
                'site_code' => 'SITE-TLPG-PRK',
                'employee_number' => 'PRK-06',
                'full_name' => 'Hanifah Belen Fauziyyah',
                'dept_code' => 'OPS',
                'pos_code' => 'CTRL-RM',
                'note' => 'Roster Terminal LPG Tj. Perak Januari 2027',
                'days' => ['L', 'S1', 'L', 'S1', 'L', 'S1', 'S1', 'S1', 'S1', 'L', 'S2', 'S2', 'S2', 'S2', 'L', 'S1', 'L', 'L', 'S1', 'S2', 'S2', 'S2', 'S1', 'L', 'S1', 'S1', 'S1', 'S2', 'S2', 'L', 'L'],
            ],
        ];

        foreach ($rosterData as $row) {
            $site = $sites[$row['site_code']];
            $dept = $depts[$row['dept_code']];
            $pos = $positions[$row['pos_code']];

            $emp = Employee::withTrashed()->where('employee_number', $row['employee_number'])->first();
            if ($emp) {
                if ($emp->trashed()) {
                    $emp->restore();
                }
            } else {
                $emp = Employee::create([
                    'employee_number' => $row['employee_number'],
                    'full_name' => $row['full_name'],
                    'join_date' => '2026-01-01',
                    'status' => EmployeeStatus::AKTIF,
                    'contract_type' => ContractType::PKWT,
                    'contract_start_date' => '2026-01-01',
                    'contract_end_date' => '2027-12-31',
                    'department_id' => $dept->id,
                    'position_id' => $pos->id,
                ]);
            }

            if (! $emp->contracts()->exists()) {
                EmployeeContract::create([
                    'employee_id' => $emp->id,
                    'contract_type' => ContractType::PKWT,
                    'contract_number' => 'KTR/'.$emp->employee_number.'/01',
                    'start_date' => '2026-01-01',
                    'end_date' => '2027-12-31',
                    'notes' => 'Kontrak aktif sesuai roster Januari 2027',
                    'is_active' => true,
                    'created_by' => $adminId,
                ]);
            }

            if (! $emp->activePlacement()->exists()) {
                EmployeePlacement::create([
                    'employee_id' => $emp->id,
                    'office_id' => $site->region?->office_id ?? $office->id,
                    'region_id' => $site->region_id,
                    'site_id' => $site->id,
                    'department_id' => $dept->id,
                    'position_id' => $pos->id,
                    'start_date' => '2026-01-01',
                    'end_date' => null,
                    'is_active' => true,
                    'change_type' => PlacementChangeType::AWAL,
                    'reason' => 'Penempatan sesuai PDF roster Januari 2027',
                    'created_by' => $adminId,
                ]);
            }

            foreach ($row['days'] as $dayIdx => $code) {
                $date = sprintf('2027-01-%02d', $dayIdx + 1);
                $isDayOff = $code === 'L';
                $shiftId = $isDayOff ? null : $shifts[$row['site_code']][$code]->id;

                Roster::updateOrCreate(
                    ['employee_id' => $emp->id, 'work_date' => $date],
                    [
                        'site_id' => $site->id,
                        'shift_id' => $shiftId,
                        'is_day_off' => $isDayOff,
                        'notes' => $row['note'],
                        'created_by' => $adminId,
                    ]
                );
            }
        }
    }
}
