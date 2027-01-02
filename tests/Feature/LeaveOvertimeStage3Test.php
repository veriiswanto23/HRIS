<?php

namespace Tests\Feature;

use App\Enums\ContractType;
use App\Enums\EmployeeStatus;
use App\Enums\PlacementChangeType;
use App\Enums\UserRole;
use App\Models\AttendanceDailySummary;
use App\Models\Department;
use App\Models\Employee;
use App\Models\EmployeePlacement;
use App\Models\Holiday;
use App\Models\LeaveBalance;
use App\Models\LeaveRequest;
use App\Models\LeaveType;
use App\Models\Office;
use App\Models\OvertimeRequest;
use App\Models\Position;
use App\Models\Region;
use App\Models\Roster;
use App\Models\Shift;
use App\Models\Site;
use App\Models\SupervisorScope;
use App\Models\User;
use App\Services\LeaveService;
use App\Services\OvertimeService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class LeaveOvertimeStage3Test extends TestCase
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

    private LeaveType $cutiTahunan;

    private LeaveType $sakit;

    private User $hr;

    private User $spvA;

    private User $empUserA;

    private User $empUserNew;

    private User $empUserB;

    private Employee $empA;

    private Employee $empNew;

    private Employee $empB;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        Carbon::setTestNow(Carbon::parse('2026-12-29 09:00:00', 'Asia/Jakarta'));

        $this->officeA = Office::create(['code' => 'KTR-A', 'name' => 'Kantor A']);
        $this->officeB = Office::create(['code' => 'KTR-B', 'name' => 'Kantor B']);
        $this->regionA = Region::create(['office_id' => $this->officeA->id, 'code' => 'WIL-A', 'name' => 'Wilayah A']);
        $this->regionB = Region::create(['office_id' => $this->officeB->id, 'code' => 'WIL-B', 'name' => 'Wilayah B']);
        $this->dept = Department::create(['code' => 'OPS', 'name' => 'Operasional']);
        $this->pos = Position::create(['department_id' => $this->dept->id, 'code' => 'TEK', 'name' => 'Teknisi', 'level' => 5]);

        $this->hr = User::create(['name' => 'HR', 'email' => 'hr3@test.local', 'password' => Hash::make('Secret123!'), 'role' => UserRole::HR, 'is_active' => true]);
        $this->spvA = User::create(['name' => 'SPV A', 'email' => 'spva3@test.local', 'password' => Hash::make('Secret123!'), 'role' => UserRole::COMMAND_CENTER, 'is_active' => true]);

        $this->siteA = Site::create(['region_id' => $this->regionA->id, 'code' => 'SITE-A', 'name' => 'Site A', 'address' => 'Jl. A', 'latitude' => -6.2, 'longitude' => 106.8, 'attendance_radius_meters' => 150, 'supervisor_user_id' => $this->spvA->id]);
        $this->siteB = Site::create(['region_id' => $this->regionB->id, 'code' => 'SITE-B', 'name' => 'Site B', 'address' => 'Jl. B', 'latitude' => -7.2, 'longitude' => 112.7, 'attendance_radius_meters' => 150]);

        SupervisorScope::create(['user_id' => $this->spvA->id, 'region_id' => $this->regionA->id, 'site_id' => null]);

        $this->cutiTahunan = LeaveType::create([
            'code' => 'CUTI-TAHUNAN',
            'name' => 'Cuti Tahunan',
            'attendance_status' => 'cuti',
            'annual_quota' => 12,
            'min_tenure_months' => 12,
            'deducts_balance' => true,
            'allow_negative_balance' => false,
            'requires_attachment' => false,
            'attachment_required_after_days' => 0,
            'min_notice_days' => 3,
            'allow_retroactive' => false,
            'max_retroactive_days' => 0,
            'max_carry_over_days' => null,
            'carry_over_expiry_month' => 6,
            'requires_hr_approval' => true,
            'is_paid' => true,
            'is_active' => true,
        ]);

        $this->sakit = LeaveType::create([
            'code' => 'SAKIT',
            'name' => 'Sakit',
            'attendance_status' => 'sakit',
            'annual_quota' => 0,
            'min_tenure_months' => 0,
            'deducts_balance' => false,
            'allow_negative_balance' => false,
            'requires_attachment' => true,
            'attachment_required_after_days' => 1,
            'min_notice_days' => 0,
            'allow_retroactive' => true,
            'max_retroactive_days' => 3,
            'max_carry_over_days' => null,
            'carry_over_expiry_month' => null,
            'requires_hr_approval' => true,
            'is_paid' => true,
            'is_active' => true,
        ]);

        // Karyawan lama (> 12 bulan kerja -> dapat 12 hari penuh)
        $this->empA = $this->makeEmp('EMP-3A', 'Karyawan Lama', '2024-01-01', $this->officeA, $this->regionA, $this->siteA);
        // Karyawan baru (< 12 bulan kerja -> 0 hari, bukan prorata!)
        $this->empNew = $this->makeEmp('EMP-3NEW', 'Karyawan Baru', '2026-06-01', $this->officeA, $this->regionA, $this->siteA);
        // Karyawan Wilayah B
        $this->empB = $this->makeEmp('EMP-3B', 'Karyawan B', '2024-01-01', $this->officeB, $this->regionB, $this->siteB);

        $this->empUserA = User::create(['name' => 'User 3A', 'email' => 'u3a@test.local', 'password' => Hash::make('Secret123!'), 'role' => UserRole::TEKNISI_CAM_GPS, 'employee_id' => $this->empA->id, 'is_active' => true]);
        $this->empUserNew = User::create(['name' => 'User 3NEW', 'email' => 'u3n@test.local', 'password' => Hash::make('Secret123!'), 'role' => UserRole::TEKNISI_CAM_GPS, 'employee_id' => $this->empNew->id, 'is_active' => true]);
        $this->empUserB = User::create(['name' => 'User 3B', 'email' => 'u3b@test.local', 'password' => Hash::make('Secret123!'), 'role' => UserRole::TEKNISI_CAM_GPS, 'employee_id' => $this->empB->id, 'is_active' => true]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function makeEmp(string $num, string $name, string $joinDate, Office $o, Region $r, Site $s): Employee
    {
        $emp = Employee::create([
            'employee_number' => $num,
            'full_name' => $name,
            'join_date' => $joinDate,
            'status' => EmployeeStatus::AKTIF,
            'contract_type' => ContractType::PKWTT,
            'contract_start_date' => $joinDate,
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
            'start_date' => $joinDate,
            'is_active' => true,
            'change_type' => PlacementChangeType::AWAL,
            'created_by' => $this->hr->id,
        ]);

        return $emp;
    }

    public function test_annual_leave_full_after_12_months_and_unlimited_carryover_expires_end_of_june(): void
    {
        $service = app(LeaveService::class);

        $balNew = $service->ensureBalance($this->empNew, $this->cutiTahunan, 2026);
        $this->assertSame(0.0, (float) $balNew->entitlement_days); // A1: bukan prorata!

        $balOld2025 = $service->ensureBalance($this->empA, $this->cutiTahunan, 2025);
        $this->assertSame(12.0, (float) $balOld2025->entitlement_days);
        $balOld2025->update(['used_days' => 2]); // sisa 10 hari

        // A2: Carry-over tanpa batas (10 hari utuh), hangus 30 Juni 2026
        $balOld2026 = $service->ensureBalance($this->empA, $this->cutiTahunan, 2026);
        $this->assertSame(10.0, (float) $balOld2026->carry_over_days);
        $this->assertSame('2026-06-30', $balOld2026->carried_expires_at->format('Y-m-d'));
        $this->assertSame(22.0, $balOld2026->availableDays('2026-06-30'));
        $this->assertSame(12.0, $balOld2026->availableDays('2026-07-01')); // carry-over hangus setelah 30 Juni!
    }

    public function test_leave_rules_h_minus_3_retroactive_h_plus_3_and_doctor_note_day_2(): void
    {
        // Cuti tahunan H-2 harus ditolak (min H-3)
        $this->actingAs($this->empUserA)->post('/cuti', [
            'leave_type_id' => $this->cutiTahunan->id,
            'start_date' => '2026-12-31',
            'end_date' => '2026-12-31',
            'reason' => 'Cuti mendadak',
        ])->assertSessionHasErrors('start_date');

        // Sakit 2 hari tanpa surat dokter harus ditolak (wajib mulai hari ke-2)
        $this->actingAs($this->empUserA)->post('/cuti', [
            'leave_type_id' => $this->sakit->id,
            'start_date' => '2026-12-28',
            'end_date' => '2026-12-29',
            'reason' => 'Sakit demam',
        ])->assertSessionHasErrors('attachment');

        // Sakit retroaktif H+4 harus ditolak (maks H+3)
        $this->actingAs($this->empUserA)->post('/cuti', [
            'leave_type_id' => $this->sakit->id,
            'start_date' => '2026-12-24',
            'end_date' => '2026-12-24',
            'reason' => 'Terlambat lapor',
        ])->assertSessionHasErrors('start_date');

        // Sakit 2 hari retroaktif H-1 DENGAN surat dokter -> diterima
        $this->actingAs($this->empUserA)->post('/cuti', [
            'leave_type_id' => $this->sakit->id,
            'start_date' => '2026-12-28',
            'end_date' => '2026-12-29',
            'reason' => 'Demam tinggi',
            'attachment' => UploadedFile::fake()->create('surat-dokter.pdf', 100, 'application/pdf'),
        ])->assertRedirect();

        $this->assertDatabaseHas('leave_requests', [
            'employee_id' => $this->empA->id,
            'leave_type_id' => $this->sakit->id,
            'status' => 'diajukan',
        ]);
    }

    public function test_tiered_approval_balance_deduction_refund_overlap_and_attendance_integration(): void
    {
        $shift = Shift::create(['site_id' => $this->siteA->id, 'code' => 'PAGI', 'name' => 'Pagi', 'start_time' => '08:00:00', 'end_time' => '17:00:00', 'working_days' => [1, 2, 3, 4, 5]]);
        Roster::create(['employee_id' => $this->empA->id, 'site_id' => $this->siteA->id, 'shift_id' => $shift->id, 'work_date' => '2027-01-04']);
        Roster::create(['employee_id' => $this->empA->id, 'site_id' => $this->siteA->id, 'shift_id' => $shift->id, 'work_date' => '2027-01-05']);

        // Karyawan baru (< 12 bulan, saldo 0) ditolak saat mengajukan cuti tahunan
        $this->actingAs($this->empUserNew)->post('/cuti', [
            'leave_type_id' => $this->cutiTahunan->id,
            'start_date' => '2027-01-04',
            'end_date' => '2027-01-04',
            'reason' => 'Uji saldo 0',
        ])->assertSessionHasErrors('total_days');

        // Pengajuan cuti tahunan 2 hari (2027-01-04 s.d. 2027-01-05)
        $this->actingAs($this->empUserA)->post('/cuti', [
            'leave_type_id' => $this->cutiTahunan->id,
            'start_date' => '2027-01-04',
            'end_date' => '2027-01-05',
            'reason' => 'Acara keluarga',
        ])->assertRedirect();

        $req = LeaveRequest::where('employee_id', $this->empA->id)->firstOrFail();

        // Pengajuan tumpang tindih ditolak
        $this->actingAs($this->empUserA)->post('/cuti', [
            'leave_type_id' => $this->cutiTahunan->id,
            'start_date' => '2027-01-05',
            'end_date' => '2027-01-06',
            'reason' => 'Bentrok tanggal',
        ])->assertSessionHasErrors('start_date');

        // Karyawan tidak bisa menyetujui pengajuannya sendiri
        $this->actingAs($this->empUserA)->post("/cuti/{$req->id}/decide", ['decision' => 'disetujui'])->assertForbidden();

        // Lapis 1: Supervisor Wilayah A menyetujui -> status menunggu_hr, saldo BELUM dipotong
        $this->actingAs($this->spvA)->post("/cuti/{$req->id}/decide", ['decision' => 'disetujui'])->assertRedirect();
        $req->refresh();
        $this->assertSame('menunggu_hr', $req->status);
        $bal = LeaveBalance::where('employee_id', $this->empA->id)->where('year', 2027)->firstOrFail();
        $this->assertSame(0.0, (float) $bal->used_days);

        // Lapis 2: HR menyetujui -> status disetujui, saldo terpotong tepat 2 hari, status harian = cuti (bukan alpha!)
        $this->actingAs($this->hr)->post("/cuti/{$req->id}/decide", ['decision' => 'disetujui'])->assertRedirect();
        $this->assertSame(2.0, (float) $bal->fresh()->used_days);

        $summary = AttendanceDailySummary::where('employee_id', $this->empA->id)->where('work_date', '2027-01-04')->firstOrFail();
        $this->assertSame('cuti', $summary->status);

        // Pembatalan wajib lewat pengajuan pembatalan ber-approval
        $this->actingAs($this->empUserA)->post("/cuti/{$req->id}/batal", ['cancellation_reason' => 'Acara diundur'])->assertRedirect();
        $this->actingAs($this->spvA)->post("/cuti/{$req->id}/decide", ['decision' => 'disetujui'])->assertRedirect();
        $this->actingAs($this->hr)->post("/cuti/{$req->id}/decide", ['decision' => 'disetujui'])->assertRedirect();

        $this->assertSame('dibatalkan', $req->fresh()->status);
        $this->assertSame(0.0, (float) $bal->fresh()->used_days); // Saldo kembali!
    }

    public function test_team_calendar_hides_medical_reasons_and_supervisor_cannot_approve_outside_scope(): void
    {
        $reqB = LeaveRequest::create([
            'employee_id' => $this->empB->id,
            'leave_type_id' => $this->sakit->id,
            'start_date' => '2026-12-30',
            'end_date' => '2026-12-30',
            'total_days' => 1,
            'reason' => 'DIAGNOSA MEDIS RAHASIA',
            'status' => 'diajukan',
            'current_step' => 'supervisor',
        ]);

        // Supervisor A tidak boleh approve di luar wilayahnya
        $this->actingAs($this->spvA)->post("/cuti/{$reqB->id}/decide", ['decision' => 'disetujui'])->assertForbidden();

        // Setujui via HR lalu cek kalender tim tidak pernah memuat alasan medis
        $reqB->update(['status' => 'disetujui', 'current_step' => 'selesai']);
        $this->actingAs($this->hr)
            ->get('/cuti/kalender-tim')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Leave/Calendar')
                ->where('events.0.category_label', 'Tidak Hadir (Sakit)')
                ->missing('events.0.reason')
                ->missing('events.0.attachment_url')
            );
    }

    public function test_overtime_rules_before_event_daily_limit_category_and_period_lock(): void
    {
        Holiday::create(['date' => '2027-01-01', 'name' => 'Tahun Baru', 'type' => 'libur_nasional']);

        // Pengajuan lembur setelah waktu mulai -> ditolak (A6: wajib sebelum lembur)
        $this->actingAs($this->empUserA)->post('/lembur', [
            'work_date' => '2026-12-28',
            'start_time' => '17:00',
            'end_time' => '19:00',
            'compensation_type' => 'uang',
            'reason' => 'Sudah lewat',
        ])->assertSessionHasErrors('planned_start');

        // Lebih dari 4 jam/hari -> ditolak
        $this->actingAs($this->empUserA)->post('/lembur', [
            'work_date' => '2027-01-01',
            'start_time' => '09:00',
            'end_time' => '14:00', // 5 jam
            'compensation_type' => 'uang',
            'reason' => 'Melebihi batas',
        ])->assertSessionHasErrors('planned_end');

        // Lembur di hari libur nasional dengan kompensasi TOIL (ganti_libur) -> diterima
        $this->actingAs($this->empUserA)->post('/lembur', [
            'work_date' => '2027-01-01',
            'start_time' => '09:00',
            'end_time' => '12:00',
            'compensation_type' => 'ganti_libur',
            'reason' => 'Piket server tahun baru',
        ])->assertRedirect();

        $ot = OvertimeRequest::firstOrFail();
        $this->assertSame('hari_libur_nasional', $ot->category);
        $this->assertSame(180, $ot->planned_minutes);
        $this->assertSame('ganti_libur', $ot->compensation_type);

        // Approval 2 lapis: Supervisor -> HR
        $this->actingAs($this->spvA)->post("/lembur/{$ot->id}/decide", ['decision' => 'disetujui'])->assertRedirect();
        $this->actingAs($this->hr)->post("/lembur/{$ot->id}/decide", ['decision' => 'disetujui', 'approved_minutes' => 150])->assertRedirect();
        $this->assertSame('disetujui', $ot->fresh()->status);
        $this->assertSame(150, $ot->fresh()->approved_minutes);

        // Kunci periode -> lembur terkunci
        $this->actingAs($this->hr)->post('/lembur/kunci-periode', ['period_month' => '2027-01'])->assertRedirect();
        $this->assertTrue($ot->fresh()->is_locked);

        // Pengajuan baru pada periode terkunci ditolak
        $this->actingAs($this->empUserA)->post('/lembur', [
            'work_date' => '2027-01-05',
            'start_time' => '17:00',
            'end_time' => '19:00',
            'compensation_type' => 'uang',
            'reason' => 'Periode sudah tutup',
        ])->assertSessionHasErrors('work_date');
    }

    public function test_overtime_form_pdf_download_and_signed_form_upload_with_anti_idor(): void
    {
        Storage::fake('local');

        $workDate = Carbon::now('Asia/Jakarta')->addDays(3)->toDateString();
        $this->actingAs($this->empUserA)->post('/lembur', [
            'work_date' => $workDate,
            'start_time' => '17:00',
            'end_time' => '19:00',
            'compensation_type' => 'uang',
            'reason' => 'Pemeliharaan kamera area dermaga',
        ])->assertRedirect();

        $ot = OvertimeRequest::latest('id')->firstOrFail();

        // 1. Download template oleh karyawan otomatis berisi data karyawan (filename pakai NIK)
        $blankRes = $this->actingAs($this->empUserA)->get(route('overtimes.form.blank'));
        $blankRes->assertOk();
        $this->assertStringContainsString('application/pdf', (string) $blankRes->headers->get('Content-Type'));
        $this->assertStringContainsString($this->empA->employee_number, (string) $blankRes->headers->get('Content-Disposition'));

        // User tanpa karyawan (HR tanpa employee_id) -> template kosong umum
        $adminWithoutEmp = User::where('role', UserRole::SUPER_ADMIN)->whereNull('employee_id')->first();
        if ($adminWithoutEmp) {
            $emptyRes = $this->actingAs($adminWithoutEmp)->get(route('overtimes.form.blank'));
            $emptyRes->assertOk();
            $this->assertStringContainsString('form-lembur-kosong.pdf', (string) $emptyRes->headers->get('Content-Disposition'));
        }

        // Pastikan template PDF memuat nama karyawan, label Pengawas Terminal, dan alamat penempatan site
        $this->siteA->update(['address' => 'Manggis, Karangasem, Bali']);
        $this->empA->load(['position', 'department', 'directSupervisor', 'activePlacement.region', 'activePlacement.site.supervisor', 'activePlacement.office']);
        $controller = app(\App\Http\Controllers\OvertimeController::class);
        $resolveLoc = new \ReflectionMethod($controller, 'resolveFormLocation');
        $resolvedLocation = $resolveLoc->invoke($controller, $this->empA, \App\Models\CompanySetting::current());
        $this->assertSame('Manggis, Karangasem', $resolvedLocation);

        $this->siteA->update(['address' => 'Kawasan Pelabuhan Tanjung Perak, Surabaya']);
        $this->empA->unsetRelation('activePlacement')->load(['activePlacement.site']);
        $this->assertSame('Surabaya', $resolveLoc->invoke($controller, $this->empA, \App\Models\CompanySetting::current()));

        $company = \App\Models\CompanySetting::current();
        $company->signatory_name = 'Nama HR Perusahaan';
        $renderedHtml = view('pdf.overtime-form', [
            'company' => $company,
            'overtime' => null,
            'employee' => $this->empA,
            'actualMinutes' => null,
            'formLocation' => $resolvedLocation,
            'terminalSupervisorName' => 'Pengawas A',
            'docNumber' => 'SPL/2027/01/________',
        ])->render();
        $this->assertStringContainsString($this->empA->full_name, $renderedHtml);
        $this->assertStringContainsString($this->empA->employee_number, $renderedHtml);
        $this->assertStringContainsString('Pengawas Terminal', $renderedHtml);
        $this->assertStringContainsString('Manggis, Karangasem,', $renderedHtml);
        $this->assertStringNotContainsString('Nama HR Perusahaan', $renderedHtml);

        // 2. Download PDF terisi: owner, SPV cakupan, dan HR boleh; karyawan lain (B) 403
        $pdfRes = $this->actingAs($this->empUserA)->get(route('overtimes.form.pdf', $ot->id));
        $pdfRes->assertOk();
        $this->assertStringContainsString('application/pdf', (string) $pdfRes->headers->get('Content-Type'));
        $this->actingAs($this->spvA)->get(route('overtimes.form.pdf', $ot->id))->assertOk();
        $this->actingAs($this->hr)->get(route('overtimes.form.pdf', $ot->id))->assertOk();
        $this->actingAs($this->empUserB)->get(route('overtimes.form.pdf', $ot->id))->assertForbidden();

        // 3. Validasi format file: .txt ditolak
        $this->actingAs($this->empUserA)->post(route('overtimes.signed-form.upload', $ot->id), [
            'signed_form' => UploadedFile::fake()->create('note.txt', 10, 'text/plain'),
        ])->assertSessionHasErrors('signed_form');

        // 4. Anti-IDOR upload: karyawan B tidak boleh unggah ke lembur karyawan A
        $this->actingAs($this->empUserB)->post(route('overtimes.signed-form.upload', $ot->id), [
            'signed_form' => UploadedFile::fake()->create('form-ttd.pdf', 120, 'application/pdf'),
        ])->assertForbidden();

        // 5. Karyawan A unggah form TTD (PDF) -> sukses, tersimpan privat & tercatat audit log
        $this->actingAs($this->empUserA)->post(route('overtimes.signed-form.upload', $ot->id), [
            'signed_form' => UploadedFile::fake()->create('spl-ttd-1.pdf', 150, 'application/pdf'),
        ])->assertRedirect();

        $ot->refresh();
        $firstPath = $ot->signed_form_path;
        $this->assertNotNull($firstPath);
        $this->assertSame('spl-ttd-1.pdf', $ot->signed_form_original_name);
        Storage::disk('local')->assertExists($firstPath);
        $this->assertTrue(\App\Models\AuditLog::where('action', 'overtime_signed_form_uploaded')->exists());

        // 6. Download form TTD: owner & HR boleh dengan header nosniff; karyawan B 403
        $dlRes = $this->actingAs($this->empUserA)->get(route('overtimes.signed-form.download', $ot->id));
        $dlRes->assertOk()->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->actingAs($this->hr)->get(route('overtimes.signed-form.download', $ot->id))->assertOk();
        $this->actingAs($this->empUserB)->get(route('overtimes.signed-form.download', $ot->id))->assertForbidden();

        // 7. Ganti file form TTD -> file lama terhapus dari penyimpanan privat
        $this->actingAs($this->empUserA)->post(route('overtimes.signed-form.upload', $ot->id), [
            'signed_form' => UploadedFile::fake()->image('spl-ttd-2.jpg'),
        ])->assertRedirect();

        $ot->refresh();
        $this->assertNotSame($firstPath, $ot->signed_form_path);
        Storage::disk('local')->assertMissing($firstPath);
        Storage::disk('local')->assertExists($ot->signed_form_path);

        // 8. Setelah lembur terkunci -> tidak boleh unggah/ganti form TTD
        $ot->update(['is_locked' => true]);
        $this->actingAs($this->empUserA)->post(route('overtimes.signed-form.upload', $ot->id), [
            'signed_form' => UploadedFile::fake()->create('spl-ttd-3.pdf', 100, 'application/pdf'),
        ])->assertForbidden();
    }
}
