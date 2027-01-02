<?php

namespace Database\Seeders;

use App\Enums\EmployeeStatus;
use App\Models\AppNotification;
use App\Models\AttendanceCorrection;
use App\Models\AttendanceRecord;
use App\Models\Employee;
use App\Models\Roster;
use App\Models\Shift;
use App\Models\Site;
use App\Models\User;
use App\Services\AttendanceService;
use Carbon\Carbon;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * SEED DATA DEVELOPMENT TAHAP 2 — HANYA CONTOH!
 */
class Stage2Seeder extends Seeder
{
    public function run(): void
    {
        if (app()->isProduction()) {
            return;
        }

        $admin = User::where('email', 'admin@contoh.internal')->first();
        $sitePerak = Site::where('code', 'SITE-TLPG-PRK')->first();
        $siteGresik = Site::where('code', 'SITE-TLPG-GRS')->first();
        $siteBwi = Site::where('code', 'SITE-TLPG-BWI')->first();
        $siteManggis = Site::where('code', 'SITE-TLPG-MGS')->first();

        // Pastikan tipe jadwal site shift tersetel dengan benar
        Site::whereIn('code', ['SITE-TLPG-PRK', 'SITE-TLPG-GRS', 'SITE-TLPG-BWI', 'SITE-TLPG-MGS'])
            ->update(['schedule_type' => 'shift']);

        // 1. Master Shift Global (Non-Shift / Reguler)
        $shiftReg = Shift::firstOrCreate(
            ['site_id' => null, 'code' => 'REG'],
            [
                'name' => 'Reguler (Non-Shift)',
                'start_time' => '08:00:00',
                'end_time' => '17:00:00',
                'late_tolerance_minutes' => 15,
                'is_overnight' => false,
                'working_days' => [1, 2, 3, 4, 5],
                'is_active' => true,
            ]
        );

        // 1a. Terminal LPG Tanjung Perak (2 Shift + Shift Dini Hari 02:00; Minggu libur)
        $shiftPerakS1 = null;
        $shiftPerakS2 = null;
        if ($sitePerak) {
            Shift::firstOrCreate(
                ['site_id' => $sitePerak->id, 'code' => 'SD'],
                [
                    'name' => 'Shift Dini Hari (Perak)',
                    'start_time' => '02:00:00',
                    'end_time' => '10:00:00',
                    'late_tolerance_minutes' => 15,
                    'is_overnight' => false,
                    'working_days' => [1, 2, 3, 4, 5, 6],
                    'is_active' => true,
                ]
            );
            $shiftPerakS1 = Shift::firstOrCreate(
                ['site_id' => $sitePerak->id, 'code' => 'S1'],
                [
                    'name' => 'Shift 1 Pagi (Perak)',
                    'start_time' => '05:00:00',
                    'end_time' => '13:00:00',
                    'late_tolerance_minutes' => 15,
                    'is_overnight' => false,
                    'working_days' => [1, 2, 3, 4, 5, 6],
                    'is_active' => true,
                ]
            );
            $shiftPerakS2 = Shift::firstOrCreate(
                ['site_id' => $sitePerak->id, 'code' => 'S2'],
                [
                    'name' => 'Shift 2 Sore (Perak)',
                    'start_time' => '13:00:00',
                    'end_time' => '21:00:00',
                    'late_tolerance_minutes' => 15,
                    'is_overnight' => false,
                    'working_days' => [1, 2, 3, 4, 5, 6],
                    'is_active' => true,
                ]
            );
        }

        // 1b. Terminal LPG MEM Gresik (3 Shift 24 jam termasuk Shift Malam lintas hari; Minggu libur)
        $shiftGresikP = null;
        if ($siteGresik) {
            $shiftGresikP = Shift::firstOrCreate(
                ['site_id' => $siteGresik->id, 'code' => 'P'],
                [
                    'name' => 'Shift 1 Pagi (Gresik)',
                    'start_time' => '06:00:00',
                    'end_time' => '14:00:00',
                    'late_tolerance_minutes' => 15,
                    'is_overnight' => false,
                    'working_days' => [1, 2, 3, 4, 5, 6],
                    'is_active' => true,
                ]
            );
            Shift::firstOrCreate(
                ['site_id' => $siteGresik->id, 'code' => 'S'],
                [
                    'name' => 'Shift 2 Siang (Gresik)',
                    'start_time' => '14:00:00',
                    'end_time' => '22:00:00',
                    'late_tolerance_minutes' => 15,
                    'is_overnight' => false,
                    'working_days' => [1, 2, 3, 4, 5, 6],
                    'is_active' => true,
                ]
            );
            Shift::firstOrCreate(
                ['site_id' => $siteGresik->id, 'code' => 'M'],
                [
                    'name' => 'Shift 3 Malam (Gresik)',
                    'start_time' => '22:00:00',
                    'end_time' => '06:00:00',
                    'late_tolerance_minutes' => 15,
                    'is_overnight' => true,
                    'working_days' => [1, 2, 3, 4, 5, 6],
                    'is_active' => true,
                ]
            );
        }

        // 1c. Terminal LPG Banyuwangi (2 Shift overlap 11:00–15:00; Minggu libur)
        $shiftBwiP = null;
        if ($siteBwi) {
            $shiftBwiP = Shift::firstOrCreate(
                ['site_id' => $siteBwi->id, 'code' => 'P'],
                [
                    'name' => 'Shift Pagi (Banyuwangi)',
                    'start_time' => '07:00:00',
                    'end_time' => '15:00:00',
                    'late_tolerance_minutes' => 15,
                    'is_overnight' => false,
                    'working_days' => [1, 2, 3, 4, 5, 6],
                    'is_active' => true,
                ]
            );
            Shift::firstOrCreate(
                ['site_id' => $siteBwi->id, 'code' => 'S'],
                [
                    'name' => 'Shift Sore (Banyuwangi)',
                    'start_time' => '11:00:00',
                    'end_time' => '19:00:00',
                    'late_tolerance_minutes' => 15,
                    'is_overnight' => false,
                    'working_days' => [1, 2, 3, 4, 5, 6],
                    'is_active' => true,
                ]
            );
        }

        // 1d. Terminal LPG Manggis (2 Shift overlap 11:00–13:00; Minggu libur)
        if ($siteManggis) {
            Shift::firstOrCreate(
                ['site_id' => $siteManggis->id, 'code' => 'P'],
                [
                    'name' => 'Shift Pagi (Manggis)',
                    'start_time' => '05:00:00',
                    'end_time' => '13:00:00',
                    'late_tolerance_minutes' => 15,
                    'is_overnight' => false,
                    'working_days' => [1, 2, 3, 4, 5, 6],
                    'is_active' => true,
                ]
            );
            Shift::firstOrCreate(
                ['site_id' => $siteManggis->id, 'code' => 'S'],
                [
                    'name' => 'Shift Sore (Manggis)',
                    'start_time' => '11:00:00',
                    'end_time' => '19:00:00',
                    'late_tolerance_minutes' => 15,
                    'is_overnight' => false,
                    'working_days' => [1, 2, 3, 4, 5, 6],
                    'is_active' => true,
                ]
            );
        }

        // 2. Roster minggu ini & minggu lalu sesuai pola masing-masing site
        $employees = Employee::with('activePlacement.site')
            ->where('status', EmployeeStatus::AKTIF->value)
            ->get();

        $thisWeekStart = now(AttendanceService::TIMEZONE)->startOfWeek(Carbon::MONDAY);
        $lastWeekStart = $thisWeekStart->copy()->subWeek();
        $attendanceService = app(AttendanceService::class);

        foreach ($employees as $emp) {
            $site = $emp->activePlacement?->site;
            $siteId = $site?->id;

            $assignedShift = match ($site?->code) {
                'SITE-TLPG-PRK' => ($emp->employee_number === 'EMP-0009' && $shiftPerakS2) ? $shiftPerakS2 : ($shiftPerakS1 ?? $shiftReg),
                'SITE-TLPG-GRS' => $shiftGresikP ?? $shiftReg,
                'SITE-TLPG-BWI' => $shiftBwiP ?? $shiftReg,
                default => $shiftReg,
            };
            $workingDays = $assignedShift->working_days ?: [1, 2, 3, 4, 5];

            foreach ([$lastWeekStart, $thisWeekStart] as $wStart) {
                for ($d = 0; $d < 7; $d++) {
                    $date = $wStart->copy()->addDays($d);
                    $isDayOff = ! in_array($date->dayOfWeekIso, $workingDays, true);

                    Roster::firstOrCreate(
                        ['employee_id' => $emp->id, 'work_date' => $date->toDateString()],
                        [
                            'site_id' => $siteId,
                            'shift_id' => $isDayOff ? null : $assignedShift->id,
                            'is_day_off' => $isDayOff,
                            'notes' => $site?->schedule_type === 'shift' ? '[CONTOH] Jadwal shift terminal' : '[CONTOH] Jadwal reguler non-shift',
                            'created_by' => $admin?->id,
                        ],
                    );
                }
            }
        }

        // 3. Contoh file selfie SVG/PNG kecil di storage privat untuk data demo
        $dummyPng = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==');
        $demoSelfiePath = 'attendance-selfies/demo/contoh-selfie.png';
        if (! Storage::disk('local')->exists($demoSelfiePath)) {
            Storage::disk('local')->put($demoSelfiePath, $dummyPng);
        }

        $today = now(AttendanceService::TIMEZONE)->toDateString();
        $empAndi = Employee::with('activePlacement.site')->where('employee_number', 'EMP-0005')->first();
        $empFajar = Employee::with('activePlacement.site')->where('employee_number', 'EMP-0006')->first();

        if ($empAndi && $empAndi->activePlacement?->site) {
            $s = $empAndi->activePlacement->site;
            if (! AttendanceRecord::where('employee_id', $empAndi->id)->where('work_date', $today)->exists()) {
                $roster = Roster::where('employee_id', $empAndi->id)->where('work_date', $today)->first();
                AttendanceRecord::create([
                    'employee_id' => $empAndi->id,
                    'placement_id' => $empAndi->activePlacement->id,
                    'site_id' => $s->id,
                    'roster_id' => $roster?->id,
                    'work_date' => $today,
                    'type' => 'clock_in',
                    'client_uuid' => Str::uuid()->toString(),
                    'client_recorded_at' => Carbon::parse($today.' 07:55:00', AttendanceService::TIMEZONE),
                    'server_received_at' => Carbon::parse($today.' 07:55:02', AttendanceService::TIMEZONE),
                    'recorded_offline' => false,
                    'latitude' => $s->latitude,
                    'longitude' => $s->longitude,
                    'accuracy_meters' => 12.5,
                    'distance_meters' => 18,
                    'geofence_radius_meters' => $s->attendance_radius_meters,
                    'is_within_radius' => true,
                    'status' => 'tepat_waktu',
                    'late_minutes' => 0,
                    'fake_gps_suspected' => false,
                    'review_status' => 'tidak_perlu',
                    'selfie_path' => $demoSelfiePath,
                    'selfie_mime' => 'image/png',
                    'device_info' => '[CONTOH] Mobile Web',
                ]);
                $attendanceService->recalculateDailySummary($empAndi->id, $today);
            }
        }

        // Contoh 1 absen di luar radius (menunggu tinjauan Command Center & HR)
        if ($empFajar && $empFajar->activePlacement?->site) {
            $s = $empFajar->activePlacement->site;
            if (! AttendanceRecord::where('employee_id', $empFajar->id)->where('work_date', $today)->exists()) {
                $roster = Roster::where('employee_id', $empFajar->id)->where('work_date', $today)->first();
                AttendanceRecord::create([
                    'employee_id' => $empFajar->id,
                    'placement_id' => $empFajar->activePlacement->id,
                    'site_id' => $s->id,
                    'roster_id' => $roster?->id,
                    'work_date' => $today,
                    'type' => 'clock_in',
                    'client_uuid' => Str::uuid()->toString(),
                    'client_recorded_at' => Carbon::parse($today.' 08:28:00', AttendanceService::TIMEZONE),
                    'server_received_at' => Carbon::parse($today.' 08:30:00', AttendanceService::TIMEZONE),
                    'recorded_offline' => true,
                    'latitude' => (float) $s->latitude + 0.0085,
                    'longitude' => (float) $s->longitude + 0.0052,
                    'accuracy_meters' => 24.0,
                    'distance_meters' => 1104,
                    'geofence_radius_meters' => $s->attendance_radius_meters,
                    'is_within_radius' => false,
                    'status' => 'di_luar_radius',
                    'late_minutes' => 28,
                    'fake_gps_suspected' => false,
                    'review_status' => 'menunggu_tinjauan',
                    'selfie_path' => $demoSelfiePath,
                    'selfie_mime' => 'image/png',
                    'device_info' => '[CONTOH] Mobile Web (Offline Sync)',
                ]);
                $attendanceService->recalculateDailySummary($empFajar->id, $today);
            }
        }

        // Contoh 1 pengajuan koreksi menunggu persetujuan
        if ($empAndi && ! AttendanceCorrection::where('employee_id', $empAndi->id)->exists()) {
            $yesterday = now(AttendanceService::TIMEZONE)->subDay()->toDateString();
            AttendanceCorrection::create([
                'employee_id' => $empAndi->id,
                'work_date' => $yesterday,
                'type' => 'clock_out',
                'requested_time' => Carbon::parse($yesterday.' 17:05:00', AttendanceService::TIMEZONE),
                'reason' => '[CONTOH] Lupa absen pulang karena sinyal di area terminal sempat hilang.',
                'status' => 'menunggu',
            ]);
        }

        // Notifikasi contoh untuk Command Center
        $cmdCenter = User::where('email', 'command.center@contoh.internal')->first();
        if ($cmdCenter && ! AppNotification::where('user_id', $cmdCenter->id)->exists()) {
            AppNotification::create([
                'user_id' => $cmdCenter->id,
                'type' => 'attendance_review_required',
                'title' => '[CONTOH] Absensi Perlu Tinjauan',
                'message' => 'Fajar Nugroho melakukan absen masuk di luar radius geofence Terminal LPG MEM Gresik (1.104 m).',
                'data' => ['work_date' => $today],
                'created_at' => now(),
            ]);
        }

        // Muat jadwal aktual Januari 2027 dari 4 PDF roster terminal
        $this->call(Jan2027RosterSeeder::class);
    }
}
