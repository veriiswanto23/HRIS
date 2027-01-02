<?php

namespace Tests\Feature;

use App\Enums\ContractType;
use App\Enums\EmployeeStatus;
use App\Enums\PlacementChangeType;
use App\Enums\UserRole;
use App\Models\AttendanceCorrection;
use App\Models\AttendanceDailySummary;
use App\Models\AttendanceRecord;
use App\Models\Department;
use App\Models\Employee;
use App\Models\EmployeePlacement;
use App\Models\Office;
use App\Models\Position;
use App\Models\Region;
use App\Models\Roster;
use App\Models\Shift;
use App\Models\ShiftSwap;
use App\Models\Site;
use App\Models\SupervisorScope;
use App\Models\User;
use App\Services\AttendanceService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class AttendanceStage2Test extends TestCase
{
    use RefreshDatabase;

    private Office $officeA;

    private Office $officeB;

    private Region $regionA;

    private Region $regionB;

    private Site $siteA;

    private Site $siteB;

    private Department $dept;

    private Position $pos;

    private Shift $shiftPagi;

    private Shift $shiftMalam;

    private User $hr;

    private User $spvA;

    private User $empUserA;

    private User $empUserB;

    private Employee $empA;

    private Employee $empB;

    private Employee $empA2;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');

        $this->officeA = Office::create(['code' => 'KTR-A', 'name' => 'Kantor A']);
        $this->officeB = Office::create(['code' => 'KTR-B', 'name' => 'Kantor B']);
        $this->regionA = Region::create(['office_id' => $this->officeA->id, 'code' => 'WIL-A', 'name' => 'Wilayah A']);
        $this->regionB = Region::create(['office_id' => $this->officeB->id, 'code' => 'WIL-B', 'name' => 'Wilayah B']);
        $this->dept = Department::create(['code' => 'OPS', 'name' => 'Operasional']);
        $this->pos = Position::create(['department_id' => $this->dept->id, 'code' => 'TEK', 'name' => 'Teknisi', 'level' => 5]);

        $this->hr = User::create(['name' => 'HR', 'email' => 'hr2@test.local', 'password' => Hash::make('Secret123!'), 'role' => UserRole::HR, 'is_active' => true]);
        $this->spvA = User::create(['name' => 'SPV A', 'email' => 'spva2@test.local', 'password' => Hash::make('Secret123!'), 'role' => UserRole::COMMAND_CENTER, 'is_active' => true]);

        $this->siteA = Site::create([
            'region_id' => $this->regionA->id,
            'code' => 'SITE-A',
            'name' => 'Site A',
            'address' => 'Jl. A',
            'latitude' => -6.2000000,
            'longitude' => 106.8000000,
            'attendance_radius_meters' => 150,
            'supervisor_user_id' => $this->spvA->id,
        ]);

        $this->siteB = Site::create([
            'region_id' => $this->regionB->id,
            'code' => 'SITE-B',
            'name' => 'Site B',
            'address' => 'Jl. B',
            'latitude' => -7.2500000,
            'longitude' => 112.7500000,
            'attendance_radius_meters' => 150,
        ]);

        SupervisorScope::create(['user_id' => $this->spvA->id, 'region_id' => $this->regionA->id, 'site_id' => null]);

        $this->shiftPagi = Shift::create([
            'site_id' => $this->siteA->id,
            'code' => 'PAGI',
            'name' => 'Shift Pagi',
            'start_time' => '08:00:00',
            'end_time' => '17:00:00',
            'late_tolerance_minutes' => 15,
            'is_overnight' => false,
            'working_days' => [1, 2, 3, 4, 5],
        ]);

        $this->shiftMalam = Shift::create([
            'site_id' => $this->siteA->id,
            'code' => 'MALAM',
            'name' => 'Shift Malam',
            'start_time' => '22:00:00',
            'end_time' => '06:00:00',
            'late_tolerance_minutes' => 15,
            'is_overnight' => true,
            'working_days' => [1, 2, 3, 4, 5, 6, 7],
        ]);

        $this->empA = $this->makeEmp('EMP-2A1', 'Karyawan A1', $this->officeA, $this->regionA, $this->siteA);
        $this->empA2 = $this->makeEmp('EMP-2A2', 'Karyawan A2', $this->officeA, $this->regionA, $this->siteA);
        $this->empB = $this->makeEmp('EMP-2B1', 'Karyawan B1', $this->officeB, $this->regionB, $this->siteB);

        $this->empUserA = User::create(['name' => 'User A1', 'email' => 'a1@test.local', 'password' => Hash::make('Secret123!'), 'role' => UserRole::TEKNISI_CAM_GPS, 'employee_id' => $this->empA->id, 'is_active' => true]);
        $this->empUserB = User::create(['name' => 'User B1', 'email' => 'b1@test.local', 'password' => Hash::make('Secret123!'), 'role' => UserRole::TEKNISI_CAM_GPS, 'employee_id' => $this->empB->id, 'is_active' => true]);
    }

    private function makeEmp(string $num, string $name, Office $o, Region $r, Site $s): Employee
    {
        $emp = Employee::create([
            'employee_number' => $num,
            'full_name' => $name,
            'join_date' => '2025-01-01',
            'status' => EmployeeStatus::AKTIF,
            'contract_type' => ContractType::PKWTT,
            'contract_start_date' => '2025-01-01',
            'department_id' => $this->dept->id,
            'position_id' => $this->pos->id,
        ]);

        EmployeePlacement::create([
            'employee_id' => $emp->id,
            'office_id' => $o->id,
            'region_id' => $r->id,
            'site_id' => $s->id,
            'department_id' => $this->dept->id,
            'position_id' => $this->pos->id,
            'start_date' => '2025-01-01',
            'end_date' => null,
            'is_active' => true,
            'change_type' => PlacementChangeType::AWAL,
            'created_by' => $this->hr->id,
        ]);

        return $emp;
    }

    private function fakeSelfie(): UploadedFile
    {
        return UploadedFile::fake()->image('selfie.jpg', 320, 320);
    }

    public function test_inside_radius_accepted_and_outside_radius_flagged_for_review(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-29 08:10:00', 'Asia/Jakarta'));

        Roster::create([
            'employee_id' => $this->empA->id,
            'site_id' => $this->siteA->id,
            'shift_id' => $this->shiftPagi->id,
            'work_date' => '2026-12-29',
            'is_day_off' => false,
        ]);

        // Dalam radius & masih dalam toleransi 15 menit (08:10 <= 08:15) -> tepat_waktu
        $resIn = $this->actingAs($this->empUserA)->postJson('/absensi', [
            'type' => 'clock_in',
            'client_uuid' => Str::uuid()->toString(),
            'latitude' => -6.2001000,
            'longitude' => 106.8001000,
            'accuracy_meters' => 15,
            'selfie' => $this->fakeSelfie(),
        ])->assertOk();

        $resIn->assertJsonPath('record.status', 'tepat_waktu');
        $resIn->assertJsonPath('record.review_status', 'tidak_perlu');

        // Di luar radius -> tetap disimpan namun ditandai di_luar_radius & menunggu_tinjauan (Rule A1)
        $resOut = $this->actingAs($this->empUserB)->postJson('/absensi', [
            'type' => 'clock_in',
            'client_uuid' => Str::uuid()->toString(),
            'latitude' => -7.2600000,
            'longitude' => 112.7600000,
            'accuracy_meters' => 20,
            'selfie' => $this->fakeSelfie(),
        ])->assertOk();

        $resOut->assertJsonPath('record.status', 'di_luar_radius');
        $resOut->assertJsonPath('record.review_status', 'menunggu_tinjauan');

        Carbon::setTestNow();
    }

    public function test_employee_cannot_clock_in_for_other_or_view_other_selfie(): void
    {
        // Tidak boleh absen atas nama karyawan lain
        $this->actingAs($this->empUserA)->postJson('/absensi', [
            'employee_id' => $this->empB->id,
            'type' => 'clock_in',
            'client_uuid' => Str::uuid()->toString(),
            'latitude' => -6.2,
            'longitude' => 106.8,
            'selfie' => $this->fakeSelfie(),
        ])->assertForbidden();

        // Buat record milik B, lalu A mencoba membuka selfie B -> 403
        $resB = $this->actingAs($this->empUserB)->postJson('/absensi', [
            'type' => 'clock_in',
            'client_uuid' => Str::uuid()->toString(),
            'latitude' => -7.25,
            'longitude' => 112.75,
            'selfie' => $this->fakeSelfie(),
        ])->assertOk();

        $recordId = $resB->json('record.id');

        $this->actingAs($this->empUserA)->get("/absensi/selfie/{$recordId}")->assertForbidden();
        $this->actingAs($this->spvA)->get("/absensi/selfie/{$recordId}")->assertForbidden();
        $this->actingAs($this->empUserB)->get("/absensi/selfie/{$recordId}")->assertOk();
        $this->actingAs($this->hr)->get("/absensi/selfie/{$recordId}")->assertOk();
    }

    public function test_clock_out_without_clock_in_and_duplicate_clock_in_are_handled_explicitly(): void
    {
        $this->actingAs($this->empUserA)->postJson('/absensi', [
            'type' => 'clock_out',
            'client_uuid' => Str::uuid()->toString(),
            'latitude' => -6.2,
            'longitude' => 106.8,
            'selfie' => $this->fakeSelfie(),
        ])->assertStatus(422)->assertJsonValidationErrors('type');

        $this->actingAs($this->empUserA)->postJson('/absensi', [
            'type' => 'clock_in',
            'client_uuid' => Str::uuid()->toString(),
            'latitude' => -6.2,
            'longitude' => 106.8,
            'selfie' => $this->fakeSelfie(),
        ])->assertOk();

        $this->actingAs($this->empUserA)->postJson('/absensi', [
            'type' => 'clock_in',
            'client_uuid' => Str::uuid()->toString(),
            'latitude' => -6.2,
            'longitude' => 106.8,
            'selfie' => $this->fakeSelfie(),
        ])->assertStatus(422)->assertJsonValidationErrors('type');
    }

    public function test_offline_sync_is_idempotent_and_preserves_original_timestamp(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-29 12:00:00', 'Asia/Jakarta'));

        $uuid = Str::uuid()->toString();
        $originalTime = '2026-12-29T07:58:00+07:00';

        $payload = [
            'type' => 'clock_in',
            'client_uuid' => $uuid,
            'client_recorded_at' => $originalTime,
            'recorded_offline' => true,
            'latitude' => -6.2000000,
            'longitude' => 106.8000000,
            'accuracy_meters' => 12,
            'selfie' => $this->fakeSelfie(),
        ];

        $first = $this->actingAs($this->empUserA)->postJson('/absensi', $payload)->assertOk();
        $second = $this->actingAs($this->empUserA)->postJson('/absensi', $payload)->assertOk();

        $this->assertFalse($first->json('already_synced'));
        $this->assertTrue($second->json('already_synced'));
        $this->assertSame(1, AttendanceRecord::where('client_uuid', $uuid)->count());

        $rec = AttendanceRecord::where('client_uuid', $uuid)->firstOrFail();
        $this->assertTrue($rec->recorded_offline);
        $this->assertSame('07:58', $rec->client_recorded_at->timezone('Asia/Jakarta')->format('H:i'));

        Carbon::setTestNow();
    }

    public function test_geofence_uses_active_placement_on_attendance_date_not_latest(): void
    {
        // Karyawan A1 dimutasi dari Site A -> Site B mulai tanggal 2026-12-25
        $oldPlacement = $this->empA->activePlacement;
        $oldPlacement->update(['end_date' => '2026-12-24', 'is_active' => false]);
        EmployeePlacement::create([
            'employee_id' => $this->empA->id,
            'office_id' => $this->officeB->id,
            'region_id' => $this->regionB->id,
            'site_id' => $this->siteB->id,
            'department_id' => $this->dept->id,
            'position_id' => $this->pos->id,
            'start_date' => '2026-12-25',
            'end_date' => null,
            'is_active' => true,
            'change_type' => PlacementChangeType::MUTASI,
            'created_by' => $this->hr->id,
        ]);

        // Offline sync untuk tanggal 2026-12-24 di koordinat Site A harus VALID (dalam radius Site A)!
        $service = app(AttendanceService::class);
        $result = $service->record($this->empA, [
            'type' => 'clock_in',
            'client_uuid' => Str::uuid()->toString(),
            'client_recorded_at' => '2026-12-24T08:00:00+07:00',
            'recorded_offline' => true,
            'latitude' => -6.2000000,
            'longitude' => 106.8000000,
            'accuracy_meters' => 10,
        ], $this->fakeSelfie(), $this->empUserA);

        $this->assertSame($this->siteA->id, $result['record']->site_id);
        $this->assertTrue($result['record']->is_within_radius);
    }

    public function test_fake_gps_indication_is_flagged_for_review(): void
    {
        $res = $this->actingAs($this->empUserA)->postJson('/absensi', [
            'type' => 'clock_in',
            'client_uuid' => Str::uuid()->toString(),
            'latitude' => -6.2000000,
            'longitude' => 106.8000000,
            'accuracy_meters' => 0,
            'is_mock_location' => true,
            'selfie' => $this->fakeSelfie(),
        ])->assertOk();

        $res->assertJsonPath('record.fake_gps_suspected', true);
        $res->assertJsonPath('record.review_status', 'menunggu_tinjauan');
    }

    public function test_overnight_shift_counts_as_one_work_day_and_late_tolerance_applies(): void
    {
        Roster::create([
            'employee_id' => $this->empA->id,
            'site_id' => $this->siteA->id,
            'shift_id' => $this->shiftMalam->id,
            'work_date' => '2026-12-28',
            'is_day_off' => false,
        ]);

        // Absen masuk terlambat (22:25 > toleransi 22:15)
        Carbon::setTestNow(Carbon::parse('2026-12-28 22:25:00', 'Asia/Jakarta'));
        $this->actingAs($this->empUserA)->postJson('/absensi', [
            'type' => 'clock_in',
            'client_uuid' => Str::uuid()->toString(),
            'latitude' => -6.2,
            'longitude' => 106.8,
            'accuracy_meters' => 10,
            'selfie' => $this->fakeSelfie(),
        ])->assertOk()->assertJsonPath('record.status', 'terlambat')->assertJsonPath('record.late_minutes', 25);

        // Absen pulang keesokan hari 2026-12-29 06:05 -> tetap masuk work_date 2026-12-28!
        Carbon::setTestNow(Carbon::parse('2026-12-29 06:05:00', 'Asia/Jakarta'));
        $this->actingAs($this->empUserA)->postJson('/absensi', [
            'type' => 'clock_out',
            'client_uuid' => Str::uuid()->toString(),
            'latitude' => -6.2,
            'longitude' => 106.8,
            'accuracy_meters' => 10,
            'selfie' => $this->fakeSelfie(),
        ])->assertOk()->assertJsonPath('record.work_date', '2026-12-28');

        $summary = AttendanceDailySummary::where('employee_id', $this->empA->id)->where('work_date', '2026-12-28')->firstOrFail();
        $this->assertSame('terlambat', $summary->status);
        $this->assertSame(460, $summary->worked_minutes); // 22:25 -> 06:05 = 7 jam 40 menit

        // Pastikan tidak ada baris alpha terpisah di 2026-12-29 tanpa jadwal
        $nextDaySummary = app(AttendanceService::class)->recalculateDailySummary($this->empA->id, '2026-12-29');
        $this->assertSame('tanpa_jadwal', $nextDaySummary->status);

        Carbon::setTestNow();
    }

    public function test_correction_approval_updates_summary_without_overwriting_original_and_rejection_does_not(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-28 08:40:00', 'Asia/Jakarta'));

        Roster::create([
            'employee_id' => $this->empA->id,
            'site_id' => $this->siteA->id,
            'shift_id' => $this->shiftPagi->id,
            'work_date' => '2026-12-28',
            'is_day_off' => false,
        ]);

        $this->actingAs($this->empUserA)->postJson('/absensi', [
            'type' => 'clock_in',
            'client_uuid' => Str::uuid()->toString(),
            'latitude' => -6.2,
            'longitude' => 106.8,
            'selfie' => $this->fakeSelfie(),
        ])->assertOk();

        $originalRecord = AttendanceRecord::firstOrFail();
        $originalTime = $originalRecord->client_recorded_at->toIso8601String();

        // Pengajuan koreksi ditolak -> tidak mengubah rekap
        $rejected = AttendanceCorrection::create([
            'employee_id' => $this->empA->id,
            'work_date' => '2026-12-28',
            'type' => 'clock_in',
            'requested_time' => Carbon::parse('2026-12-28 07:55:00', 'Asia/Jakarta'),
            'reason' => 'Ditolak karena tidak ada bukti',
            'status' => 'menunggu',
        ]);

        $this->actingAs($this->spvA)->post("/absensi/koreksi/{$rejected->id}/review", [
            'decision' => 'ditolak',
            'review_notes' => 'Bukti tidak memadai',
        ])->assertRedirect();

        $summaryAfterReject = AttendanceDailySummary::where('employee_id', $this->empA->id)->where('work_date', '2026-12-28')->firstOrFail();
        $this->assertSame('terlambat', $summaryAfterReject->status);
        $this->assertFalse($summaryAfterReject->is_corrected);

        // Pengajuan koreksi disetujui -> mengubah rekap, record asli TIDAK ditimpa
        $approved = AttendanceCorrection::create([
            'employee_id' => $this->empA->id,
            'work_date' => '2026-12-28',
            'type' => 'clock_in',
            'requested_time' => Carbon::parse('2026-12-28 07:55:00', 'Asia/Jakarta'),
            'reason' => 'Kendala jaringan di site',
            'status' => 'menunggu',
        ]);

        $this->actingAs($this->spvA)->post("/absensi/koreksi/{$approved->id}/review", [
            'decision' => 'disetujui',
            'review_notes' => 'Sudah diverifikasi',
        ])->assertRedirect();

        $summaryAfterApprove = $summaryAfterReject->fresh();
        $this->assertSame('hadir', $summaryAfterApprove->status);
        $this->assertTrue($summaryAfterApprove->is_corrected);
        $this->assertSame($originalTime, $originalRecord->fresh()->client_recorded_at->toIso8601String());

        Carbon::setTestNow();
    }

    public function test_supervisor_cannot_review_outside_region_and_excel_export_works(): void
    {
        $recB = AttendanceRecord::create([
            'employee_id' => $this->empB->id,
            'site_id' => $this->siteB->id,
            'work_date' => '2026-12-29',
            'type' => 'clock_in',
            'client_uuid' => Str::uuid()->toString(),
            'client_recorded_at' => now(),
            'server_received_at' => now(),
            'latitude' => -7.25,
            'longitude' => 112.75,
            'is_within_radius' => false,
            'status' => 'di_luar_radius',
            'review_status' => 'menunggu_tinjauan',
            'selfie_path' => 'dummy.jpg',
        ]);

        $this->actingAs($this->spvA)->post("/absensi/{$recB->id}/review", ['decision' => 'diterima'])->assertForbidden();

        $r1 = Roster::create(['employee_id' => $this->empB->id, 'site_id' => $this->siteB->id, 'shift_id' => $this->shiftPagi->id, 'work_date' => '2026-12-30']);
        $r2 = Roster::create(['employee_id' => $this->empA2->id, 'site_id' => $this->siteA->id, 'shift_id' => $this->shiftMalam->id, 'work_date' => '2026-12-30']);

        $swapB = ShiftSwap::create([
            'requester_employee_id' => $this->empB->id,
            'target_employee_id' => $this->empA2->id,
            'requester_roster_id' => $r1->id,
            'target_roster_id' => $r2->id,
            'reason' => 'Urusan keluarga',
            'status' => 'menunggu',
        ]);

        $this->actingAs($this->spvA)->post("/absensi/tukar-shift/{$swapB->id}/review", ['decision' => 'disetujui'])->assertForbidden();

        // Ekspor Excel .xlsx asli
        $this->actingAs($this->hr)
            ->get('/absensi/rekap/export?start_date=2026-12-01&end_date=2026-12-31')
            ->assertOk()
            ->assertHeader('content-type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    }

    public function test_per_site_shifts_early_morning_0200_and_monthly_roster_bulk_fill(): void
    {
        $this->seed(\Database\Seeders\DatabaseSeeder::class);
        $this->seed(\Database\Seeders\Stage2Seeder::class);

        $perak = Site::where('code', 'SITE-TLPG-PRK')->firstOrFail();
        $gresik = Site::where('code', 'SITE-TLPG-GRS')->firstOrFail();
        $bwi = Site::where('code', 'SITE-TLPG-BWI')->firstOrFail();
        $manggis = Site::where('code', 'SITE-TLPG-MGS')->firstOrFail();
        $kr = Site::where('code', 'SITE-KR01')->firstOrFail();

        $this->assertSame('shift', $perak->schedule_type);
        $this->assertSame('shift', $gresik->schedule_type);
        $this->assertSame('shift', $bwi->schedule_type);
        $this->assertSame('shift', $manggis->schedule_type);
        $this->assertSame('non_shift', $kr->schedule_type);

        // Perak: SD 02:00–10:00, S1 05:00–13:00, S2 13:00–21:00
        $shiftSd = Shift::where('site_id', $perak->id)->where('code', 'SD')->firstOrFail();
        $this->assertSame('02:00:00', $shiftSd->start_time);
        $this->assertSame('10:00:00', $shiftSd->end_time);

        // Gresik: P 06:00–14:00, S 14:00–22:00, M 22:00–06:00 (overnight)
        $shiftGresikM = Shift::where('site_id', $gresik->id)->where('code', 'M')->firstOrFail();
        $this->assertTrue($shiftGresikM->is_overnight);
        $this->assertSame('22:00:00', $shiftGresikM->start_time);

        // Banyuwangi: P 07:00–15:00, S 11:00–19:00
        $this->assertSame('07:00:00', Shift::where('site_id', $bwi->id)->where('code', 'P')->value('start_time'));
        $this->assertSame('11:00:00', Shift::where('site_id', $bwi->id)->where('code', 'S')->value('start_time'));

        // Manggis: P 05:00–13:00, S 11:00–19:00
        $this->assertSame('05:00:00', Shift::where('site_id', $manggis->id)->where('code', 'P')->value('start_time'));
        $this->assertSame('11:00:00', Shift::where('site_id', $manggis->id)->where('code', 'S')->value('start_time'));

        // Global Non-Shift: REG 08:00–17:00
        $shiftReg = Shift::whereNull('site_id')->where('code', 'REG')->firstOrFail();
        $this->assertSame('08:00:00', $shiftReg->start_time);

        // Uji absen shift dini hari 02:00 di Site A: 02:08 tepat waktu, 10:05 pulang pada work_date yang sama
        Roster::create([
            'employee_id' => $this->empA->id,
            'site_id' => $this->siteA->id,
            'shift_id' => $shiftSd->id,
            'work_date' => '2027-01-04',
            'is_day_off' => false,
        ]);

        Carbon::setTestNow(Carbon::parse('2027-01-04 02:08:00', 'Asia/Jakarta'));
        $this->actingAs($this->empUserA)->postJson('/absensi', [
            'type' => 'clock_in',
            'client_uuid' => Str::uuid()->toString(),
            'latitude' => -6.2,
            'longitude' => 106.8,
            'accuracy_meters' => 10,
            'selfie' => $this->fakeSelfie(),
        ])->assertOk()->assertJsonPath('record.status', 'tepat_waktu')->assertJsonPath('record.late_minutes', 0);

        Carbon::setTestNow(Carbon::parse('2027-01-04 10:05:00', 'Asia/Jakarta'));
        $this->actingAs($this->empUserA)->postJson('/absensi', [
            'type' => 'clock_out',
            'client_uuid' => Str::uuid()->toString(),
            'latitude' => -6.2,
            'longitude' => 106.8,
            'accuracy_meters' => 10,
            'selfie' => $this->fakeSelfie(),
        ])->assertOk()->assertJsonPath('record.work_date', '2027-01-04');
        Carbon::setTestNow();

        // Uji tampilan roster bulanan (Januari 2027 = 31 hari)
        $this->actingAs($this->hr)
            ->get(route('rosters.index', ['view' => 'month', 'month' => '2027-01']))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('viewMode', 'month')
                ->where('month', '2027-01')
                ->has('days', 31)
            );

        // Uji isi pola otomatis Non-Shift (REG Sen–Jum) untuk seminggu penuh tanpa menimpa sel yang sudah ada
        $this->actingAs($this->hr)
            ->post(route('rosters.fill-regular'), [
                'start_date' => '2027-01-04',
                'end_date' => '2027-01-10',
                'shift_id' => $shiftReg->id,
                'site_id' => $this->siteA->id,
            ])
            ->assertRedirect();

        // 2027-01-04 tetap SD (tidak tertimpa!)
        $this->assertSame(
            $shiftSd->id,
            Roster::where('employee_id', $this->empA->id)->where('work_date', '2027-01-04')->value('shift_id')
        );
        // 2027-01-05 (Selasa) terisi REG, 2027-01-10 (Minggu) otomatis Libur
        $this->assertSame(
            $shiftReg->id,
            Roster::where('employee_id', $this->empA->id)->where('work_date', '2027-01-05')->value('shift_id')
        );
        $this->assertTrue(
            (bool) Roster::where('employee_id', $this->empA->id)->where('work_date', '2027-01-10')->value('is_day_off')
        );

        // Verifikasi Jan2027RosterSeeder memuat 22 karyawan x 31 hari = 682 jadwal secara idempoten
        $jan2027EmpNumbers = array_merge(
            ['MGS-01', 'MGS-02', 'MGS-03', 'MGS-04'],
            ['BWI-01', 'BWI-02', 'BWI-03', 'BWI-04'],
            ['GRS-01', 'GRS-02', 'GRS-03', 'GRS-04', 'GRS-05', 'GRS-06', 'GRS-07', 'GRS-08'],
            ['PRK-01', 'PRK-02', 'PRK-03', 'PRK-04', 'PRK-05', 'PRK-06'],
        );
        $jan2027EmpIds = Employee::whereIn('employee_number', $jan2027EmpNumbers)->pluck('id');
        $this->assertCount(22, $jan2027EmpIds);
        $this->assertSame(
            682,
            Roster::whereIn('employee_id', $jan2027EmpIds)
                ->whereBetween('work_date', ['2027-01-01', '2027-01-31'])
                ->count()
        );

        // Spot-check sel sesuai PDF:
        // - MGS-01 (Muhammad Akhya Fajar) 2027-01-01 = P, 2027-01-11 = S, 2027-01-03 = L
        $mgs01 = Employee::where('employee_number', 'MGS-01')->firstOrFail();
        $this->assertSame('P', Roster::with('shift')->where('employee_id', $mgs01->id)->where('work_date', '2027-01-01')->first()->shift?->code);
        $this->assertSame('S', Roster::with('shift')->where('employee_id', $mgs01->id)->where('work_date', '2027-01-11')->first()->shift?->code);
        $this->assertTrue((bool) Roster::where('employee_id', $mgs01->id)->where('work_date', '2027-01-03')->value('is_day_off'));

        // - GRS-01 (Zuhair Almu Farid Badjidih) 2027-01-01 = M (malam)
        $grs01 = Employee::where('employee_number', 'GRS-01')->firstOrFail();
        $this->assertSame('M', Roster::with('shift')->where('employee_id', $grs01->id)->where('work_date', '2027-01-01')->first()->shift?->code);

        // - PRK-01 (Hadiansyah Rachmawan Putra) 2027-01-01 = S2, 2027-01-11 = S1
        $prk01 = Employee::where('employee_number', 'PRK-01')->firstOrFail();
        $this->assertSame('S2', Roster::with('shift')->where('employee_id', $prk01->id)->where('work_date', '2027-01-01')->first()->shift?->code);
        $this->assertSame('S1', Roster::with('shift')->where('employee_id', $prk01->id)->where('work_date', '2027-01-11')->first()->shift?->code);

        // Idempotensi: dijalankan ulang (termasuk jika wilayah/site pernah di-soft-delete!) tidak error duplicate key
        $manggis->delete();
        Region::where('code', 'WIL-TLPG-MGS')->firstOrFail()->delete();
        $this->seed(\Database\Seeders\Jan2027RosterSeeder::class);
        $this->assertFalse(Region::where('code', 'WIL-TLPG-MGS')->firstOrFail()->trashed());
        $this->assertFalse(Site::where('code', 'SITE-TLPG-MGS')->firstOrFail()->trashed());
        $this->assertSame(
            682,
            Roster::whereIn('employee_id', $jan2027EmpIds)
                ->whereBetween('work_date', ['2027-01-01', '2027-01-31'])
                ->count()
        );
    }
}
