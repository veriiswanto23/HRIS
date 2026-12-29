<?php

namespace App\Http\Controllers;

use App\Enums\AppModule;
use App\Enums\EmployeeStatus;
use App\Enums\UserRole;
use App\Models\Employee;
use App\Models\EmployeeSalary;
use App\Models\EmployeeTaxBpjsProfile;
use App\Models\PtkpRate;
use App\Models\Region;
use App\Models\RegionalAllowance;
use App\Models\Site;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\PermissionService;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class SettingsController extends Controller
{
    public function __construct(
        private readonly PermissionService $permissionService,
    ) {}

    private function authorizeSettingsAccess(Request $request): void
    {
        abort_unless(
            $request->user()->canAccessModule('settings'),
            403,
            'Anda tidak memiliki hak akses untuk membuka Pengaturan.',
        );
    }

    public function index(Request $request): Response
    {
        $this->authorizeSettingsAccess($request);

        $user = $request->user();
        $canManageUsers = $user->role->canManageUsers();
        $canManageCompany = $user->hasRole(UserRole::SUPER_ADMIN, UserRole::HR);
        $requestedTab = $request->string('tab')->toString();
        $activeTab = in_array($requestedTab, ['gaji', 'wilayah', 'perusahaan', 'role', 'permission'], true) ? $requestedTab : 'gaji';
        if (in_array($activeTab, ['role', 'permission'], true) && ! $canManageUsers) {
            $activeTab = 'gaji';
        }
        if ($activeTab === 'perusahaan' && ! $canManageCompany) {
            $activeTab = 'gaji';
        }

        $search = trim($request->string('search')->toString());
        $regionFilter = $request->integer('region_id') ?: null;
        $roleFilter = $request->string('role')->toString();

        // Tab 1: Gaji & BPJS per Karyawan
        $employeesQuery = Employee::query()
            ->with([
                'activePlacement.region:id,code,name',
                'activePlacement.site:id,code,name',
                'department:id,name',
                'position:id,name',
            ])
            ->where('status', EmployeeStatus::AKTIF->value)
            ->when($search !== '' && $activeTab === 'gaji', function ($q) use ($search) {
                $q->where(function ($sub) use ($search) {
                    $sub->where('full_name', 'ilike', "%{$search}%")
                        ->orWhere('employee_number', 'ilike', "%{$search}%");
                });
            })
            ->when($regionFilter, function ($q) use ($regionFilter) {
                $q->whereHas('activePlacement', fn ($p) => $p->where('region_id', $regionFilter));
            })
            ->orderBy('full_name');

        $employees = $employeesQuery->get()->map(function (Employee $emp) {
            $salaryHistory = EmployeeSalary::where('employee_id', $emp->id)
                ->orderByDesc('effective_date')
                ->orderByDesc('id')
                ->get();

            $activeSalary = $salaryHistory->firstWhere('is_active', true) ?? $salaryHistory->first();
            $taxProfile = EmployeeTaxBpjsProfile::where('employee_id', $emp->id)
                ->where('is_active', true)
                ->first();

            return [
                'id' => $emp->id,
                'employee_number' => $emp->employee_number,
                'full_name' => $emp->full_name,
                'department_name' => $emp->department?->name,
                'position_name' => $emp->position?->name,
                'region_id' => $emp->activePlacement?->region_id,
                'region_name' => $emp->activePlacement?->region?->name ?? 'Belum Ditempatkan',
                'site_id' => $emp->activePlacement?->site_id,
                'site_name' => $emp->activePlacement?->site?->name ?? 'Kantor Pusat',
                'active_salary' => $activeSalary ? [
                    'id' => $activeSalary->id,
                    'base_salary_idr' => $activeSalary->base_salary_idr,
                    'tunj_jab_idr' => (int) ($activeSalary->fixed_allowances['TUNJ_JAB'] ?? 0),
                    'meal_allowance_per_day_idr' => $activeSalary->meal_allowance_per_day_idr,
                    'transport_allowance_per_day_idr' => $activeSalary->transport_allowance_per_day_idr,
                    'effective_date' => $activeSalary->effective_date?->format('Y-m-d'),
                    'notes' => $activeSalary->notes,
                ] : null,
                'salary_history' => $salaryHistory->take(10)->map(fn (EmployeeSalary $s) => [
                    'id' => $s->id,
                    'base_salary_idr' => $s->base_salary_idr,
                    'tunj_jab_idr' => (int) ($s->fixed_allowances['TUNJ_JAB'] ?? 0),
                    'meal_allowance_per_day_idr' => $s->meal_allowance_per_day_idr,
                    'transport_allowance_per_day_idr' => $s->transport_allowance_per_day_idr,
                    'effective_date' => $s->effective_date?->format('Y-m-d'),
                    'end_date' => $s->end_date?->format('Y-m-d'),
                    'is_active' => $s->is_active,
                    'notes' => $s->notes,
                ])->values(),
                'tax_bpjs' => $taxProfile ? [
                    'ptkp_status' => $taxProfile->ptkp_status,
                    'bpjs_kes_active' => (bool) $taxProfile->bpjs_kes_active,
                    'bpjs_tk_active' => (bool) $taxProfile->bpjs_tk_active,
                    'bpjs_jp_active' => (bool) $taxProfile->bpjs_jp_active,
                    'bpjs_jkk_rate_percent' => (string) $taxProfile->bpjs_jkk_rate_percent,
                    'effective_date' => $taxProfile->effective_date?->format('Y-m-d'),
                ] : null,
            ];
        });

        // Tab 2: Tunjangan Daerah & Acuan Wilayah
        $regions = Region::withCount(['activePlacements'])
            ->orderBy('name')
            ->get(['id', 'code', 'name', 'is_active']);

        $sites = Site::with('region:id,name')
            ->orderBy('name')
            ->get(['id', 'region_id', 'code', 'name', 'is_active']);

        $regionalAllowances = RegionalAllowance::with(['region:id,code,name', 'site:id,code,name'])
            ->orderByDesc('is_active')
            ->orderBy('region_id')
            ->orderByDesc('effective_date')
            ->get()
            ->map(fn (RegionalAllowance $ra) => [
                'id' => $ra->id,
                'region_id' => $ra->region_id,
                'region_code' => $ra->region?->code,
                'region_name' => $ra->region?->name,
                'site_id' => $ra->site_id,
                'site_name' => $ra->site?->name,
                'amount_idr' => $ra->amount_idr,
                'effective_date' => $ra->effective_date?->format('Y-m-d'),
                'is_active' => $ra->is_active,
                'notes' => $ra->notes,
            ]);

        // Hitung jumlah karyawan aktif per wilayah & site untuk preview form gaji massal
        $activeCountBySite = DB::table('employee_placements as ep')
            ->join('employees as e', 'e.id', '=', 'ep.employee_id')
            ->where('ep.is_active', true)
            ->where('e.status', EmployeeStatus::AKTIF->value)
            ->whereNotNull('ep.site_id')
            ->groupBy('ep.site_id')
            ->select('ep.site_id', DB::raw('COUNT(DISTINCT ep.employee_id) as total'))
            ->pluck('total', 'site_id');

        $ptkpStatuses = PtkpRate::distinct()->orderBy('status')->pluck('status')->values();
        if ($ptkpStatuses->isEmpty()) {
            $ptkpStatuses = collect(['TK/0', 'TK/1', 'TK/2', 'TK/3', 'K/0', 'K/1', 'K/2', 'K/3']);
        }

        // Tab 3: Pengguna & Role + Tab 4: Permission Modul (hanya super_admin)
        $users = null;
        $rolePermissions = [];
        if ($canManageUsers) {
            $users = User::query()
                ->with([
                    'employee:id,employee_number,full_name',
                    'supervisorScopes.region:id,code,name',
                    'supervisorScopes.site:id,code,name',
                    'modulePermissions:id,user_id,module',
                ])
                ->when($search !== '' && $activeTab === 'role', function ($q) use ($search) {
                    $q->where(function ($sub) use ($search) {
                        $sub->where('name', 'ilike', "%{$search}%")
                            ->orWhere('email', 'ilike', "%{$search}%");
                    });
                })
                ->when($roleFilter !== '', fn ($q) => $q->where('role', $roleFilter))
                ->orderBy('name')
                ->paginate(15)
                ->withQueryString()
                ->through(fn (User $u) => [
                    'id' => $u->id,
                    'name' => $u->name,
                    'email' => $u->email,
                    'role' => $u->role->value,
                    'role_label' => $u->role->label(),
                    'use_custom_permissions' => (bool) $u->use_custom_permissions,
                    'custom_modules' => $u->modulePermissions->pluck('module')->values()->all(),
                    'effective_modules_count' => count($u->allowedModules()),
                    'is_active' => $u->is_active,
                    'must_change_password' => $u->must_change_password,
                    'last_login_at' => $u->last_login_at?->format('d/m/Y H:i'),
                    'employee' => $u->employee ? [
                        'id' => $u->employee->id,
                        'employee_number' => $u->employee->employee_number,
                        'full_name' => $u->employee->full_name,
                    ] : null,
                    'region_ids' => $u->supervisorScopes->whereNotNull('region_id')->pluck('region_id')->values()->all(),
                    'site_ids' => $u->supervisorScopes->whereNotNull('site_id')->pluck('site_id')->values()->all(),
                    'scope_labels' => $u->supervisorScopes->map(function ($s) {
                        if ($s->region) {
                            return 'Wilayah: '.$s->region->name;
                        }

                        return $s->site ? 'Site: '.$s->site->name : null;
                    })->filter()->values()->all(),
                ]);

            foreach (UserRole::cases() as $r) {
                $rolePermissions[$r->value] = $this->permissionService->getRoleModules($r);
            }
        }

        $company = \App\Models\CompanySetting::current();

        return Inertia::render('Settings/Index', [
            'activeTab' => $activeTab,
            'canManageUsers' => $canManageUsers,
            'canManageCompany' => $canManageCompany,
            'companySetting' => [
                'name' => $company->name ?: config('app.name', 'HRIS Internal'),
                'tagline' => $company->tagline ?? '',
                'address' => $company->address ?? '',
                'city' => $company->city ?? '',
                'province' => $company->province ?? '',
                'postal_code' => $company->postal_code ?? '',
                'phone' => $company->phone ?? '',
                'email' => $company->email ?? '',
                'website' => $company->website ?? '',
                'npwp' => $company->npwp ?? '',
                'signatory_name' => $company->signatory_name ?? '',
                'signatory_title' => $company->signatory_title ?? '',
                'footer_note' => $company->footer_note ?? '',
                'logo_url' => $company->logoUrl(),
                'favicon_url' => $company->favicon_path ? $company->faviconUrl() : null,
            ],
            'filters' => [
                'search' => $search,
                'region_id' => $regionFilter ? (string) $regionFilter : '',
                'role' => $roleFilter,
            ],
            'employees' => $employees,
            'regions' => $regions->map(fn ($r) => [
                'id' => $r->id,
                'code' => $r->code,
                'name' => $r->name,
                'is_active' => $r->is_active,
                'active_employees_count' => (int) $r->active_placements_count,
            ]),
            'sites' => $sites->map(fn ($s) => [
                'id' => $s->id,
                'region_id' => $s->region_id,
                'region_name' => $s->region?->name,
                'code' => $s->code,
                'name' => $s->name,
                'is_active' => $s->is_active,
                'active_employees_count' => (int) ($activeCountBySite[$s->id] ?? 0),
            ]),
            'regionalAllowances' => $regionalAllowances,
            'ptkpStatuses' => $ptkpStatuses,
            'users' => $users,
            'roleOptions' => UserRole::options(),
            'moduleOptions' => AppModule::options(),
            'rolePermissions' => $rolePermissions,
            'employeeOptions' => Employee::orderBy('full_name')->get(['id', 'employee_number', 'full_name']),
        ]);
    }

    public function storeEmployeeSalary(Request $request, Employee $employee): RedirectResponse
    {
        $this->authorizeSettingsAccess($request);

        $validated = $request->validate([
            'base_salary_idr' => ['required', 'integer', 'min:0'],
            'tunj_jab_idr' => ['nullable', 'integer', 'min:0'],
            'meal_allowance_per_day_idr' => ['nullable', 'integer', 'min:0'],
            'transport_allowance_per_day_idr' => ['nullable', 'integer', 'min:0'],
            'effective_date' => ['required', 'date'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        $this->appendSalaryRecord($employee, $validated, $request->user()->id);

        AuditLogger::log(
            'salary_updated',
            $employee,
            null,
            [
                'base_salary_idr' => (int) $validated['base_salary_idr'],
                'tunj_jab_idr' => (int) ($validated['tunj_jab_idr'] ?? 0),
                'effective_date' => $validated['effective_date'],
            ],
            "Memperbarui gaji pokok {$employee->full_name} melalui Pengaturan",
            actor: $request->user(),
        );

        return back()->with('success', "Riwayat gaji baru untuk {$employee->full_name} berhasil disimpan.");
    }

    public function storeEmployeeTaxBpjs(Request $request, Employee $employee): RedirectResponse
    {
        $this->authorizeSettingsAccess($request);

        $validated = $request->validate([
            'ptkp_status' => ['required', Rule::in(['TK/0', 'TK/1', 'TK/2', 'TK/3', 'K/0', 'K/1', 'K/2', 'K/3'])],
            'bpjs_kes_active' => ['boolean'],
            'bpjs_tk_active' => ['boolean'],
            'bpjs_jp_active' => ['boolean'],
            'bpjs_jkk_rate_percent' => ['required', 'numeric', 'min:0', 'max:5'],
            'effective_date' => ['required', 'date'],
        ]);

        DB::transaction(function () use ($employee, $validated, $request) {
            EmployeeTaxBpjsProfile::where('employee_id', $employee->id)
                ->where('is_active', true)
                ->update(['is_active' => false]);

            $profile = EmployeeTaxBpjsProfile::create([
                'employee_id' => $employee->id,
                'ptkp_status' => $validated['ptkp_status'],
                'bpjs_kes_active' => (bool) ($validated['bpjs_kes_active'] ?? false),
                'bpjs_tk_active' => (bool) ($validated['bpjs_tk_active'] ?? false),
                'bpjs_jp_active' => (bool) ($validated['bpjs_jp_active'] ?? false),
                'bpjs_jkk_rate_percent' => $validated['bpjs_jkk_rate_percent'],
                'effective_date' => $validated['effective_date'],
                'is_active' => true,
            ]);

            AuditLogger::log(
                'tax_bpjs_updated',
                $employee,
                null,
                $profile->toArray(),
                "Memperbarui profil PTKP/BPJS {$employee->full_name} ({$profile->ptkp_status})",
                actor: $request->user(),
            );
        });

        return back()->with('success', "Profil PTKP & BPJS {$employee->full_name} berhasil diperbarui.");
    }

    public function storeRegionalAllowance(Request $request): RedirectResponse
    {
        $this->authorizeSettingsAccess($request);

        $validated = $request->validate([
            'region_id' => ['required', 'exists:regions,id'],
            'site_id' => ['nullable', 'exists:sites,id'],
            'amount_idr' => ['required', 'integer', 'min:0'],
            'effective_date' => ['required', 'date'],
            'is_active' => ['boolean'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        if (! empty($validated['site_id'])) {
            $site = Site::findOrFail($validated['site_id']);
            if ((int) $site->region_id !== (int) $validated['region_id']) {
                return back()->with('error', 'Site yang dipilih tidak berada di dalam wilayah tersebut.');
            }
        }

        $allowance = RegionalAllowance::updateOrCreate(
            [
                'region_id' => $validated['region_id'],
                'site_id' => $validated['site_id'] ?: null,
                'effective_date' => $validated['effective_date'],
            ],
            [
                'amount_idr' => (int) $validated['amount_idr'],
                'is_active' => (bool) ($validated['is_active'] ?? true),
                'notes' => $validated['notes'] ?? null,
            ],
        );

        AuditLogger::log(
            'regional_allowance_saved',
            $allowance,
            null,
            $allowance->toArray(),
            "Menyimpan tunjangan daerah Rp {$allowance->amount_idr} berlaku {$allowance->effective_date->format('Y-m-d')}",
            actor: $request->user(),
        );

        return back()->with('success', 'Tunjangan daerah per wilayah/site berhasil disimpan.');
    }

    public function toggleRegionalAllowance(Request $request, RegionalAllowance $regionalAllowance): RedirectResponse
    {
        $this->authorizeSettingsAccess($request);

        $regionalAllowance->update(['is_active' => ! $regionalAllowance->is_active]);

        AuditLogger::log(
            'regional_allowance_toggled',
            $regionalAllowance,
            null,
            ['is_active' => $regionalAllowance->is_active],
            ($regionalAllowance->is_active ? 'Mengaktifkan' : 'Menonaktifkan')." tunjangan daerah #{$regionalAllowance->id}",
            actor: $request->user(),
        );

        return back()->with('success', 'Status tunjangan daerah berhasil diperbarui.');
    }

    public function applyBulkSalaryByRegion(Request $request): RedirectResponse
    {
        $this->authorizeSettingsAccess($request);

        $validated = $request->validate([
            'region_id' => ['required', 'exists:regions,id'],
            'site_id' => ['nullable', 'exists:sites,id'],
            'base_salary_idr' => ['required', 'integer', 'min:0'],
            'update_allowances' => ['boolean'],
            'tunj_jab_idr' => ['nullable', 'integer', 'min:0'],
            'meal_allowance_per_day_idr' => ['nullable', 'integer', 'min:0'],
            'transport_allowance_per_day_idr' => ['nullable', 'integer', 'min:0'],
            'effective_date' => ['required', 'date'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        if (! empty($validated['site_id'])) {
            $site = Site::findOrFail($validated['site_id']);
            if ((int) $site->region_id !== (int) $validated['region_id']) {
                return back()->with('error', 'Site yang dipilih tidak berada di dalam wilayah tersebut.');
            }
        }

        $region = Region::findOrFail($validated['region_id']);
        $siteId = $validated['site_id'] ?: null;

        $employees = Employee::where('status', EmployeeStatus::AKTIF->value)
            ->whereHas('activePlacement', function ($q) use ($region, $siteId) {
                $q->where('region_id', $region->id);
                if ($siteId) {
                    $q->where('site_id', $siteId);
                }
            })
            ->get();

        if ($employees->isEmpty()) {
            return back()->with('error', 'Tidak ada karyawan aktif yang ditempatkan di wilayah/site tersebut.');
        }

        $updateAllowances = (bool) ($validated['update_allowances'] ?? false);

        DB::transaction(function () use ($employees, $validated, $updateAllowances, $region, $siteId, $request) {
            foreach ($employees as $emp) {
                $prev = EmployeeSalary::where('employee_id', $emp->id)
                    ->where('is_active', true)
                    ->first();

                $payload = [
                    'base_salary_idr' => (int) $validated['base_salary_idr'],
                    'tunj_jab_idr' => $updateAllowances
                        ? (int) ($validated['tunj_jab_idr'] ?? 0)
                        : (int) ($prev?->fixed_allowances['TUNJ_JAB'] ?? 0),
                    'meal_allowance_per_day_idr' => $updateAllowances
                        ? (int) ($validated['meal_allowance_per_day_idr'] ?? 0)
                        : (int) ($prev?->meal_allowance_per_day_idr ?? 0),
                    'transport_allowance_per_day_idr' => $updateAllowances
                        ? (int) ($validated['transport_allowance_per_day_idr'] ?? 0)
                        : (int) ($prev?->transport_allowance_per_day_idr ?? 0),
                    'effective_date' => $validated['effective_date'],
                    'notes' => $validated['notes'] ?: "Penetapan gaji pokok wilayah {$region->name}",
                ];

                $this->appendSalaryRecord($emp, $payload, $request->user()->id);
            }

            AuditLogger::log(
                'bulk_salary_updated_by_region',
                $region,
                null,
                [
                    'region_id' => $region->id,
                    'site_id' => $siteId,
                    'base_salary_idr' => (int) $validated['base_salary_idr'],
                    'effective_date' => $validated['effective_date'],
                    'affected_employees' => $employees->count(),
                ],
                "Menerapkan gaji pokok Rp {$validated['base_salary_idr']} untuk {$employees->count()} karyawan aktif di wilayah {$region->name}",
                actor: $request->user(),
            );
        });

        return back()->with('success', "Gaji pokok baru berhasil diterapkan ke {$employees->count()} karyawan aktif di {$region->name} (riwayat lama tetap tersimpan).");
    }

    public function updateRolePermissions(Request $request): RedirectResponse
    {
        abort_unless($request->user()->role->canManageUsers(), 403);

        $validated = $request->validate([
            'role' => ['required', Rule::in(UserRole::values())],
            'modules' => ['array'],
            'modules.*' => ['string', Rule::in(AppModule::values())],
        ]);

        $role = UserRole::from($validated['role']);
        if ($role === UserRole::SUPER_ADMIN) {
            return back()->with('warning', 'Super Admin selalu memiliki seluruh akses modul demi mencegah terkunci.');
        }

        $this->permissionService->syncRoleModules(
            $role,
            $validated['modules'] ?? [],
            $request->user(),
        );

        return back()->with('success', "Permission modul untuk role {$role->label()} berhasil disimpan.");
    }

    /**
     * Menyimpan riwayat gaji baru secara append-only tanpa menimpa riwayat lama
     * sekaligus menjaga CHECK constraint end_date >= effective_date pada PostgreSQL.
     *
     * @param  array<string, mixed>  $data
     */
    private function appendSalaryRecord(Employee $employee, array $data, ?int $actorId): EmployeeSalary
    {
        return DB::transaction(function () use ($employee, $data, $actorId) {
            $newEff = Carbon::parse($data['effective_date']);
            $prevActive = EmployeeSalary::where('employee_id', $employee->id)
                ->where('is_active', true)
                ->lockForUpdate()
                ->get();

            $existingFixed = [];
            foreach ($prevActive as $prev) {
                $existingFixed = $prev->fixed_allowances ?? [];
                $closeDate = $newEff->copy()->subDay();
                $safeEndDate = $closeDate->lt($prev->effective_date)
                    ? $prev->effective_date->format('Y-m-d')
                    : $closeDate->format('Y-m-d');

                $prev->update([
                    'is_active' => false,
                    'end_date' => $safeEndDate,
                ]);
            }

            $fixed = $existingFixed;
            $tunjJab = (int) ($data['tunj_jab_idr'] ?? 0);
            if ($tunjJab > 0) {
                $fixed['TUNJ_JAB'] = $tunjJab;
            } else {
                unset($fixed['TUNJ_JAB']);
            }

            return EmployeeSalary::create([
                'employee_id' => $employee->id,
                'base_salary_idr' => (int) $data['base_salary_idr'],
                'fixed_allowances' => $fixed,
                'meal_allowance_per_day_idr' => (int) ($data['meal_allowance_per_day_idr'] ?? 0),
                'transport_allowance_per_day_idr' => (int) ($data['transport_allowance_per_day_idr'] ?? 0),
                'effective_date' => $newEff->toDateString(),
                'is_active' => true,
                'notes' => $data['notes'] ?? null,
                'created_by' => $actorId,
            ]);
        });
    }
}
