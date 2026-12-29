<?php

namespace Tests\Feature;

use App\Enums\ContractType;
use App\Enums\EmployeeStatus;
use App\Enums\PlacementChangeType;
use App\Enums\UserRole;
use App\Models\AuditLog;
use App\Models\Department;
use App\Models\Employee;
use App\Models\EmployeePlacement;
use App\Models\Office;
use App\Models\Position;
use App\Models\Region;
use App\Models\Site;
use App\Models\SupervisorScope;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Inertia\Testing\AssertableInertia as Assert;
use LogicException;
use Tests\TestCase;

class HrisFoundationTest extends TestCase
{
    use RefreshDatabase;

    private Office $officeA;

    private Office $officeB;

    private Region $regionA;

    private Region $regionB;

    private Site $siteA1;

    private Site $siteA2;

    private Site $siteB1;

    private Department $dept;

    private Position $pos;

    private User $superAdmin;

    private User $hr;

    private User $finance;

    private User $spvRegionA;

    private User $spvSiteA1;

    protected function setUp(): void
    {
        parent::setUp();

        $this->officeA = Office::create(['code' => 'KTR-A', 'name' => 'Kantor A', 'is_active' => true]);
        $this->officeB = Office::create(['code' => 'KTR-B', 'name' => 'Kantor B', 'is_active' => true]);

        $this->regionA = Region::create(['office_id' => $this->officeA->id, 'code' => 'WIL-A', 'name' => 'Wilayah A', 'is_active' => true]);
        $this->regionB = Region::create(['office_id' => $this->officeB->id, 'code' => 'WIL-B', 'name' => 'Wilayah B', 'is_active' => true]);

        $this->dept = Department::create(['code' => 'OPS', 'name' => 'Operasional', 'is_active' => true]);
        $this->pos = Position::create(['department_id' => $this->dept->id, 'code' => 'TEK', 'name' => 'Teknisi', 'level' => 5, 'is_active' => true]);

        $this->superAdmin = User::create([
            'name' => 'Super Admin',
            'email' => 'admin@test.local',
            'password' => Hash::make('Secret123!'),
            'role' => UserRole::SUPER_ADMIN,
            'is_active' => true,
        ]);

        $this->hr = User::create([
            'name' => 'HR User',
            'email' => 'hr@test.local',
            'password' => Hash::make('Secret123!'),
            'role' => UserRole::HR,
            'is_active' => true,
        ]);

        $this->finance = User::create([
            'name' => 'Finance User',
            'email' => 'finance@test.local',
            'password' => Hash::make('Secret123!'),
            'role' => UserRole::FINANCE,
            'is_active' => true,
        ]);

        $this->spvRegionA = User::create([
            'name' => 'Supervisor Wilayah A',
            'email' => 'spv.a@test.local',
            'password' => Hash::make('Secret123!'),
            'role' => UserRole::COMMAND_CENTER,
            'is_active' => true,
        ]);

        $this->spvSiteA1 = User::create([
            'name' => 'Supervisor Site A1',
            'email' => 'spv.a1@test.local',
            'password' => Hash::make('Secret123!'),
            'role' => UserRole::COMMAND_CENTER,
            'is_active' => true,
        ]);

        $this->siteA1 = Site::create([
            'region_id' => $this->regionA->id,
            'code' => 'SITE-A1',
            'name' => 'Site A1',
            'address' => 'Jl. A1',
            'latitude' => -6.2000000,
            'longitude' => 106.8000000,
            'attendance_radius_meters' => 150,
            'supervisor_user_id' => $this->spvSiteA1->id,
        ]);

        $this->siteA2 = Site::create([
            'region_id' => $this->regionA->id,
            'code' => 'SITE-A2',
            'name' => 'Site A2',
            'address' => 'Jl. A2',
            'latitude' => -6.2100000,
            'longitude' => 106.8100000,
            'attendance_radius_meters' => 150,
        ]);

        $this->siteB1 = Site::create([
            'region_id' => $this->regionB->id,
            'code' => 'SITE-B1',
            'name' => 'Site B1',
            'address' => 'Jl. B1',
            'latitude' => -7.2000000,
            'longitude' => 112.7000000,
            'attendance_radius_meters' => 150,
        ]);

        SupervisorScope::create(['user_id' => $this->spvRegionA->id, 'region_id' => $this->regionA->id, 'site_id' => null]);
        SupervisorScope::create(['user_id' => $this->spvSiteA1->id, 'region_id' => null, 'site_id' => $this->siteA1->id]);
    }

    private function createPlacedEmployee(string $number, string $name, Office $office, Region $region, ?Site $site, ?string $contractEndDate = null): Employee
    {
        $employee = Employee::create([
            'employee_number' => $number,
            'full_name' => $name,
            'email' => strtolower($number).'@test.local',
            'join_date' => '2025-01-01',
            'status' => EmployeeStatus::AKTIF,
            'contract_type' => $contractEndDate ? ContractType::PKWT : ContractType::PKWTT,
            'contract_start_date' => '2025-01-01',
            'contract_end_date' => $contractEndDate,
            'department_id' => $this->dept->id,
            'position_id' => $this->pos->id,
            'nik_ktp' => '3171012345678901',
            'npwp' => '09.123.456.7-012.000',
            'bpjs_number' => '0009876543210',
            'bank_name' => 'BCA',
            'bank_account_name' => $name,
            'bank_account_number' => '880011223344',
        ]);

        EmployeePlacement::create([
            'employee_id' => $employee->id,
            'office_id' => $office->id,
            'region_id' => $region->id,
            'site_id' => $site?->id,
            'department_id' => $this->dept->id,
            'position_id' => $this->pos->id,
            'start_date' => '2025-01-01',
            'is_active' => true,
            'change_type' => PlacementChangeType::AWAL,
            'created_by' => $this->hr->id,
        ]);

        return $employee;
    }

    public function test_unauthenticated_users_cannot_access_internal_pages(): void
    {
        $this->get('/dashboard')->assertRedirect('/login');
        $this->get('/karyawan')->assertRedirect('/login');
        $this->get('/organisasi/kantor')->assertRedirect('/login');
        $this->get('/organisasi/wilayah')->assertRedirect('/login');
        $this->get('/organisasi/site')->assertRedirect('/login');
        $this->get('/pengguna')->assertRedirect('/login');
        $this->get('/audit-log')->assertRedirect('/login');
    }

    public function test_supervisor_cannot_see_employees_outside_region_in_list_search_or_direct_url(): void
    {
        $empA1 = $this->createPlacedEmployee('EMP-A1', 'Karyawan Site A1', $this->officeA, $this->regionA, $this->siteA1);
        $empA2 = $this->createPlacedEmployee('EMP-A2', 'Karyawan Site A2', $this->officeA, $this->regionA, $this->siteA2);
        $empB1 = $this->createPlacedEmployee('EMP-B1', 'Rahasia Wilayah B', $this->officeB, $this->regionB, $this->siteB1);

        // Supervisor Wilayah A melihat A1 & A2, TIDAK melihat B1
        $this->actingAs($this->spvRegionA)
            ->get('/karyawan')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Employees/Index')
                ->has('employees.data', 2)
                ->where('employees.data', fn ($items) => ! collect($items)->pluck('id')->contains($empB1->id))
            );

        // Pencarian nama karyawan Wilayah B oleh Supervisor Wilayah A harus kosong
        $this->actingAs($this->spvRegionA)
            ->get('/karyawan?search=Rahasia')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->has('employees.data', 0));

        // Akses URL langsung ke karyawan Wilayah B harus 403
        $this->actingAs($this->spvRegionA)
            ->get("/karyawan/{$empB1->id}")
            ->assertForbidden();

        // Akses URL langsung ke karyawan Wilayah A boleh 200
        $this->actingAs($this->spvRegionA)
            ->get("/karyawan/{$empA1->id}")
            ->assertOk();

        // Supervisor per Site (A1 saja) TIDAK bisa melihat karyawan di Site A2 maupun B1
        $this->actingAs($this->spvSiteA1)
            ->get('/karyawan')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->has('employees.data', 1)
                ->where('employees.data.0.id', $empA1->id)
            );

        $this->actingAs($this->spvSiteA1)
            ->get("/karyawan/{$empA2->id}")
            ->assertForbidden();
    }

    public function test_only_super_admin_and_hr_can_view_unmasked_sensitive_data(): void
    {
        $emp = $this->createPlacedEmployee('EMP-SENS', 'Uji Sensitif', $this->officeA, $this->regionA, $this->siteA1);

        $empUser = User::create([
            'name' => 'Uji Sensitif',
            'email' => 'emp.sens@test.local',
            'password' => Hash::make('Secret123!'),
            'role' => UserRole::TEKNISI_CAM_GPS,
            'employee_id' => $emp->id,
            'is_active' => true,
        ]);

        // HR melihat penuh
        $this->actingAs($this->hr)
            ->get("/karyawan/{$emp->id}")
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('employee.sensitive_visible', true)
                ->where('employee.nik_ktp', '3171012345678901')
                ->where('employee.bank_account_number', '880011223344')
            );

        // Super Admin melihat penuh
        $this->actingAs($this->superAdmin)
            ->get("/karyawan/{$emp->id}")
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('employee.sensitive_visible', true)
                ->where('employee.nik_ktp', '3171012345678901')
            );

        // Supervisor, Finance, dan Karyawan hanya melihat tersamar
        foreach ([$this->spvRegionA, $this->finance, $empUser] as $viewer) {
            $this->actingAs($viewer)
                ->get("/karyawan/{$emp->id}")
                ->assertOk()
                ->assertInertia(fn (Assert $page) => $page
                    ->where('employee.sensitive_visible', false)
                    ->where('employee.nik_ktp', '•••• •••• 8901')
                    ->where('employee.bpjs_number', '•••• •••• 3210')
                    ->where('employee.bank_account_number', '•••• •••• 3344')
                );
        }
    }

    public function test_hr_can_create_organization_master_and_employee_and_audit_logs_are_recorded_sanitized(): void
    {
        $this->actingAs($this->hr)->post('/organisasi/kantor', [
            'code' => 'KTR-BARU',
            'name' => 'Kantor Baru',
            'address' => 'Jl. Baru',
        ])->assertRedirect();

        $office = Office::where('code', 'KTR-BARU')->firstOrFail();

        $this->actingAs($this->hr)->post('/organisasi/wilayah', [
            'office_id' => $office->id,
            'code' => 'WIL-BARU',
            'name' => 'Wilayah Baru',
        ])->assertRedirect();

        $region = Region::where('code', 'WIL-BARU')->firstOrFail();

        $this->actingAs($this->hr)->post('/organisasi/site', [
            'region_id' => $region->id,
            'code' => 'SITE-BARU',
            'name' => 'Site Baru',
            'address' => 'Jl. Site Baru',
            'latitude' => -6.5,
            'longitude' => 107.1,
            'attendance_radius_meters' => 120,
        ])->assertRedirect();

        $site = Site::where('code', 'SITE-BARU')->firstOrFail();

        $this->actingAs($this->hr)->post('/karyawan', [
            'employee_number' => 'EMP-9001',
            'full_name' => 'Karyawan Baru',
            'email' => 'baru@test.local',
            'join_date' => '2026-01-10',
            'status' => 'aktif',
            'contract_type' => 'PKWT',
            'contract_start_date' => '2026-01-10',
            'contract_end_date' => '2027-01-09',
            'department_id' => $this->dept->id,
            'position_id' => $this->pos->id,
            'nik_ktp' => '3201999988887777',
            'bank_account_number' => '9988776655',
            'place_now' => true,
            'placement_office_id' => $office->id,
            'placement_region_id' => $region->id,
            'placement_site_id' => $site->id,
            'placement_start_date' => '2026-01-10',
        ])->assertRedirect();

        $employee = Employee::where('employee_number', 'EMP-9001')->firstOrFail();

        $this->assertDatabaseHas('audit_logs', [
            'auditable_type' => 'Employee',
            'auditable_id' => $employee->id,
            'action' => 'created',
        ]);

        // Pastikan nilai sensitif mentah TIDAK PERNAH tersimpan di audit_logs
        $auditJson = AuditLog::where('auditable_type', 'Employee')
            ->where('auditable_id', $employee->id)
            ->pluck('new_values')
            ->map(fn ($v) => json_encode($v))
            ->implode(' ');

        $this->assertStringNotContainsString('3201999988887777', $auditJson);
        $this->assertStringNotContainsString('9988776655', $auditJson);
        $this->assertStringContainsString('[DISAMARKAN]', $auditJson);
    }

    public function test_employee_cannot_have_two_active_placements_at_database_level(): void
    {
        $emp = $this->createPlacedEmployee('EMP-DUP', 'Uji Duplikat', $this->officeA, $this->regionA, $this->siteA1);

        $this->expectException(QueryException::class);

        EmployeePlacement::create([
            'employee_id' => $emp->id,
            'office_id' => $this->officeA->id,
            'region_id' => $this->regionA->id,
            'site_id' => $this->siteA2->id,
            'department_id' => $this->dept->id,
            'position_id' => $this->pos->id,
            'start_date' => '2026-02-01',
            'is_active' => true,
            'change_type' => PlacementChangeType::MUTASI,
            'created_by' => $this->hr->id,
        ]);
    }

    public function test_mutation_closes_old_placement_and_creates_new_history_record(): void
    {
        $emp = $this->createPlacedEmployee('EMP-MUT', 'Uji Mutasi', $this->officeA, $this->regionA, $this->siteA1);

        $this->actingAs($this->hr)->post("/karyawan/{$emp->id}/mutasi", [
            'office_id' => $this->officeB->id,
            'region_id' => $this->regionB->id,
            'site_id' => $this->siteB1->id,
            'department_id' => $this->dept->id,
            'position_id' => $this->pos->id,
            'start_date' => '2026-06-01',
            'change_type' => 'mutasi',
            'reason' => 'Rotasi proyek Wilayah B',
        ])->assertRedirect();

        $placements = $emp->placements()->reorder()->orderBy('start_date')->get();
        $this->assertCount(2, $placements);

        $old = $placements[0];
        $new = $placements[1];

        $this->assertFalse($old->is_active);
        $this->assertSame('2026-05-31', $old->end_date->format('Y-m-d'));
        $this->assertTrue($new->is_active);
        $this->assertNull($new->end_date);
        $this->assertSame($this->siteB1->id, $new->site_id);

        $this->assertDatabaseHas('audit_logs', [
            'auditable_type' => 'Employee',
            'auditable_id' => $emp->id,
            'action' => 'mutated',
        ]);
    }

    public function test_inconsistent_hierarchy_and_invalid_dates_are_rejected(): void
    {
        $emp = $this->createPlacedEmployee('EMP-VAL', 'Uji Validasi', $this->officeA, $this->regionA, $this->siteA1);

        // Site B1 tidak berada di Region A -> harus ditolak
        $this->actingAs($this->hr)->post("/karyawan/{$emp->id}/mutasi", [
            'office_id' => $this->officeA->id,
            'region_id' => $this->regionA->id,
            'site_id' => $this->siteB1->id,
            'department_id' => $this->dept->id,
            'position_id' => $this->pos->id,
            'start_date' => '2026-06-01',
            'change_type' => 'mutasi',
        ])->assertSessionHasErrors('site_id');

        // Tanggal akhir kontrak sebelum tanggal mulai -> harus ditolak
        $this->actingAs($this->hr)->post("/karyawan/{$emp->id}/kontrak", [
            'contract_type' => 'PKWT',
            'start_date' => '2026-06-01',
            'end_date' => '2026-05-01',
        ])->assertSessionHasErrors('end_date');
    }

    public function test_expiring_contracts_and_unplaced_employees_appear_on_dashboard(): void
    {
        $soonExpiring = $this->createPlacedEmployee(
            'EMP-EXP',
            'Kontrak Hampir Habis',
            $this->officeA,
            $this->regionA,
            $this->siteA1,
            now()->addDays(15)->format('Y-m-d'),
        );

        $unplaced = Employee::create([
            'employee_number' => 'EMP-NOPLACE',
            'full_name' => 'Tanpa Penempatan',
            'join_date' => now()->subDays(2)->format('Y-m-d'),
            'status' => EmployeeStatus::AKTIF,
            'contract_type' => ContractType::PKWTT,
            'contract_start_date' => now()->subDays(2)->format('Y-m-d'),
            'department_id' => $this->dept->id,
            'position_id' => $this->pos->id,
        ]);

        $this->actingAs($this->hr)
            ->get('/dashboard')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Dashboard/Index')
                ->where('stats.expiring_contracts', 1)
                ->where('stats.unplaced_employees', 1)
                ->where('expiringContracts.0.id', $soonExpiring->id)
                ->where('unplacedEmployees.0.id', $unplaced->id)
            );
    }

    public function test_unauthorized_roles_cannot_mutate_data_or_access_admin_pages(): void
    {
        $emp = $this->createPlacedEmployee('EMP-LOCK', 'Terkunci', $this->officeA, $this->regionA, $this->siteA1);

        $this->actingAs($this->spvRegionA)->post('/organisasi/kantor', ['code' => 'X', 'name' => 'X'])->assertForbidden();
        $this->actingAs($this->spvRegionA)->post("/karyawan/{$emp->id}/mutasi", [])->assertForbidden();
        $this->actingAs($this->spvRegionA)->get('/pengguna')->assertForbidden();
        $this->actingAs($this->spvRegionA)->get('/audit-log')->assertForbidden();
        $this->actingAs($this->hr)->get('/pengguna')->assertForbidden();
        $this->actingAs($this->finance)->get('/audit-log')->assertForbidden();
    }

    public function test_soft_delete_preserves_history_and_audit_log_is_append_only(): void
    {
        $emp = $this->createPlacedEmployee('EMP-DEL', 'Nonaktif', $this->officeA, $this->regionA, $this->siteA1);

        $this->actingAs($this->hr)->delete("/karyawan/{$emp->id}")->assertRedirect('/karyawan');

        $this->assertSoftDeleted('employees', ['id' => $emp->id]);
        $this->assertDatabaseHas('employee_placements', [
            'employee_id' => $emp->id,
            'is_active' => false,
        ]);

        $log = AuditLog::latest('id')->firstOrFail();

        $this->expectException(LogicException::class);
        $log->update(['action' => 'tampered']);
    }

    public function test_forced_password_change_blocks_other_pages_until_updated(): void
    {
        $user = User::create([
            'name' => 'User Baru',
            'email' => 'newbie@test.local',
            'password' => Hash::make('TempPass123!'),
            'role' => UserRole::HR,
            'is_active' => true,
            'must_change_password' => true,
        ]);

        $this->actingAs($user)
            ->get('/dashboard')
            ->assertRedirect('/password/change');

        $this->actingAs($user)
            ->put('/password/change', [
                'current_password' => 'TempPass123!',
                'password' => 'NewSecure456!',
                'password_confirmation' => 'NewSecure456!',
            ])
            ->assertRedirect('/dashboard');

        $this->assertFalse($user->fresh()->must_change_password);
    }
}
