<?php

namespace App\Http\Controllers;

use App\Enums\ContractType;
use App\Enums\EmployeeStatus;
use App\Enums\PlacementChangeType;
use App\Enums\UserRole;
use App\Models\Department;
use App\Models\Employee;
use App\Models\EmployeeContract;
use App\Models\Office;
use App\Models\Position;
use App\Models\Region;
use App\Models\Site;
use App\Services\AuditLogger;
use App\Services\PlacementService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class EmployeeController extends Controller
{
    public function __construct(
        private readonly PlacementService $placementService,
    ) {}

    public function index(Request $request): Response
    {
        $user = $request->user();
        Gate::authorize('viewAny', Employee::class);

        $search = trim($request->string('search')->toString());
        $officeId = $request->integer('office_id') ?: null;
        $regionId = $request->integer('region_id') ?: null;
        $siteId = $request->integer('site_id') ?: null;
        $status = $request->string('status')->toString();
        $unplacedOnly = $request->boolean('unplaced');

        $query = Employee::query()
            ->visibleTo($user)
            ->with([
                'department:id,code,name',
                'position:id,code,name',
                'activePlacement.office:id,code,name',
                'activePlacement.region:id,code,name',
                'activePlacement.site:id,code,name',
            ])
            ->when($search !== '', function ($q) use ($search) {
                $q->where(function ($sub) use ($search) {
                    $sub->where('full_name', 'ilike', "%{$search}%")
                        ->orWhere('employee_number', 'ilike', "%{$search}%")
                        ->orWhere('email', 'ilike', "%{$search}%")
                        ->orWhere('phone', 'ilike', "%{$search}%");
                });
            })
            ->when($status !== '', fn ($q) => $q->where('status', $status))
            ->when($officeId, fn ($q) => $q->whereHas('activePlacement', fn ($pq) => $pq->where('office_id', $officeId)))
            ->when($regionId, fn ($q) => $q->whereHas('activePlacement', fn ($pq) => $pq->where('region_id', $regionId)))
            ->when($siteId, fn ($q) => $q->whereHas('activePlacement', fn ($pq) => $pq->where('site_id', $siteId)))
            ->when($unplacedOnly && $user->role->hasGlobalVisibility(), fn ($q) => $q->whereDoesntHave('activePlacement'));

        $employees = $query
            ->orderBy('full_name')
            ->paginate(12)
            ->withQueryString()
            ->through(fn (Employee $employee) => $employee->toSafeArray($user, false));

        // Opsi filter organisasi dibatasi sesuai cakupan supervisor
        $regionsQuery = Region::orderBy('name');
        $sitesQuery = Site::orderBy('name');

        if ($user->hasRole(UserRole::SUPERVISOR)) {
            $visibleSiteIds = $user->effectiveVisibleSiteIds();
            $sitesQuery->whereIn('id', empty($visibleSiteIds) ? [0] : $visibleSiteIds);

            $managedRegionIds = $user->managedRegionIds();
            $siteRegionIds = empty($visibleSiteIds)
                ? []
                : Site::whereIn('id', $visibleSiteIds)->pluck('region_id')->unique()->all();
            $allowedRegionIds = array_values(array_unique(array_merge($managedRegionIds, $siteRegionIds)));
            $regionsQuery->whereIn('id', empty($allowedRegionIds) ? [0] : $allowedRegionIds);
        }

        return Inertia::render('Employees/Index', [
            'employees' => $employees,
            'filters' => [
                'search' => $search,
                'office_id' => $officeId,
                'region_id' => $regionId,
                'site_id' => $siteId,
                'status' => $status,
                'unplaced' => $unplacedOnly,
            ],
            'options' => [
                'offices' => Office::orderBy('name')->get(['id', 'code', 'name']),
                'regions' => $regionsQuery->get(['id', 'office_id', 'code', 'name']),
                'sites' => $sitesQuery->get(['id', 'region_id', 'code', 'name']),
                'statuses' => EmployeeStatus::options(),
            ],
        ]);
    }

    public function create(): Response
    {
        Gate::authorize('create', Employee::class);

        return Inertia::render('Employees/Form', [
            'employee' => null,
            'options' => $this->formOptions(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        Gate::authorize('create', Employee::class);
        $user = $request->user();

        $validated = $request->validate([
            'employee_number' => ['required', 'string', 'max:50', Rule::unique('employees', 'employee_number')],
            'full_name' => ['required', 'string', 'max:150'],
            'email' => ['nullable', 'email', 'max:150', Rule::unique('employees', 'email')],
            'phone' => ['nullable', 'string', 'max:40'],
            'birth_date' => ['nullable', 'date', 'before:today'],
            'address' => ['nullable', 'string', 'max:1000'],
            'join_date' => ['required', 'date'],
            'status' => ['required', Rule::in(EmployeeStatus::values())],
            'contract_type' => ['required', Rule::in(ContractType::values())],
            'contract_start_date' => ['required', 'date'],
            'contract_end_date' => ['nullable', 'date', 'after_or_equal:contract_start_date'],
            'department_id' => ['required', 'exists:departments,id'],
            'position_id' => ['required', 'exists:positions,id'],
            'direct_supervisor_id' => ['nullable', 'exists:employees,id'],

            'nik_ktp' => ['nullable', 'string', 'max:32'],
            'npwp' => ['nullable', 'string', 'max:32'],
            'bpjs_number' => ['nullable', 'string', 'max:32'],
            'bank_name' => ['nullable', 'string', 'max:80'],
            'bank_account_name' => ['nullable', 'string', 'max:150'],
            'bank_account_number' => ['nullable', 'string', 'max:50'],

            // Opsional penempatan awal langsung saat tambah karyawan
            'place_now' => ['boolean'],
            'placement_office_id' => ['nullable', 'required_if:place_now,true', 'exists:offices,id'],
            'placement_region_id' => ['nullable', 'required_if:place_now,true', 'exists:regions,id'],
            'placement_site_id' => ['nullable', 'exists:sites,id'],
            'placement_start_date' => ['nullable', 'required_if:place_now,true', 'date'],
            'placement_reason' => ['nullable', 'string', 'max:500'],
        ], [
            'employee_number.required' => 'Nomor induk karyawan wajib diisi.',
            'employee_number.unique' => 'Nomor induk karyawan sudah terdaftar.',
            'contract_end_date.after_or_equal' => 'Tanggal berakhir kontrak tidak boleh sebelum tanggal mulai kontrak.',
            'birth_date.before' => 'Tanggal lahir harus sebelum hari ini.',
        ]);

        if (! empty($validated['place_now'])) {
            $this->placementService->validateHierarchy(
                (int) $validated['placement_office_id'],
                (int) $validated['placement_region_id'],
                ! empty($validated['placement_site_id']) ? (int) $validated['placement_site_id'] : null,
            );
        }

        $employee = DB::transaction(function () use ($validated, $user) {
            $employee = Employee::create([
                'employee_number' => strtoupper(trim($validated['employee_number'])),
                'full_name' => trim($validated['full_name']),
                'email' => $validated['email'] ?? null,
                'phone' => $validated['phone'] ?? null,
                'birth_date' => $validated['birth_date'] ?? null,
                'address' => $validated['address'] ?? null,
                'join_date' => $validated['join_date'],
                'status' => $validated['status'],
                'contract_type' => $validated['contract_type'],
                'contract_start_date' => $validated['contract_start_date'],
                'contract_end_date' => $validated['contract_end_date'] ?? null,
                'department_id' => $validated['department_id'],
                'position_id' => $validated['position_id'],
                'direct_supervisor_id' => $validated['direct_supervisor_id'] ?? null,
                'nik_ktp' => $validated['nik_ktp'] ?? null,
                'npwp' => $validated['npwp'] ?? null,
                'bpjs_number' => $validated['bpjs_number'] ?? null,
                'bank_name' => $validated['bank_name'] ?? null,
                'bank_account_name' => $validated['bank_account_name'] ?? null,
                'bank_account_number' => $validated['bank_account_number'] ?? null,
            ]);

            EmployeeContract::create([
                'employee_id' => $employee->id,
                'contract_type' => $employee->contract_type,
                'start_date' => $employee->contract_start_date,
                'end_date' => $employee->contract_end_date,
                'notes' => 'Kontrak awal saat pendaftaran karyawan',
                'is_active' => true,
                'created_by' => $user->id,
            ]);

            AuditLogger::log(
                action: 'created',
                auditable: $employee,
                oldValues: null,
                newValues: $employee->toAuditSnapshot(),
                description: "Menambahkan karyawan {$employee->full_name} ({$employee->employee_number})",
                actor: $user,
            );

            if (! empty($validated['place_now'])) {
                $this->placementService->assignOrMutate($employee, [
                    'office_id' => $validated['placement_office_id'],
                    'region_id' => $validated['placement_region_id'],
                    'site_id' => $validated['placement_site_id'] ?? null,
                    'department_id' => $validated['department_id'],
                    'position_id' => $validated['position_id'],
                    'direct_supervisor_id' => $validated['direct_supervisor_id'] ?? null,
                    'start_date' => $validated['placement_start_date'],
                    'change_type' => PlacementChangeType::AWAL->value,
                    'reason' => $validated['placement_reason'] ?? 'Penempatan awal',
                ], $user);
            }

            return $employee;
        });

        return redirect()->route('employees.show', $employee)
            ->with('success', "Data karyawan {$employee->full_name} berhasil disimpan.");
    }

    public function show(Request $request, Employee $employee): Response
    {
        $user = $request->user();
        Gate::authorize('view', $employee);

        $employee->load([
            'department:id,code,name',
            'position:id,code,name',
            'directSupervisor:id,employee_number,full_name',
            'activePlacement.office:id,code,name',
            'activePlacement.region:id,code,name',
            'activePlacement.site:id,code,name',
            'placements.office:id,code,name',
            'placements.region:id,code,name',
            'placements.site:id,code,name',
            'placements.department:id,code,name',
            'placements.position:id,code,name',
            'placements.directSupervisor:id,employee_number,full_name',
            'placements.creator:id,name',
            'contracts.creator:id,name',
        ]);

        if ($user->canViewSensitiveData()) {
            AuditLogger::log(
                action: 'sensitive_viewed',
                auditable: $employee,
                description: "Membuka detail karyawan (dengan akses data sensitif): {$employee->employee_number}",
                actor: $user,
                request: $request,
            );
        }

        return Inertia::render('Employees/Show', [
            'employee' => $employee->toSafeArray($user, true),
            'placements' => $employee->placements->map(fn ($p) => [
                'id' => $p->id,
                'office_id' => $p->office_id,
                'office_name' => $p->office?->name,
                'region_id' => $p->region_id,
                'region_name' => $p->region?->name,
                'site_id' => $p->site_id,
                'site_name' => $p->site?->name,
                'department_name' => $p->department?->name,
                'position_name' => $p->position?->name,
                'direct_supervisor_name' => $p->directSupervisor?->full_name,
                'start_date' => $p->start_date?->format('Y-m-d'),
                'end_date' => $p->end_date?->format('Y-m-d'),
                'is_active' => $p->is_active,
                'change_type' => $p->change_type?->value,
                'change_type_label' => $p->change_type?->label(),
                'reason' => $p->reason,
                'created_by_name' => $p->creator?->name,
            ]),
            'contracts' => $employee->contracts->map(fn ($c) => [
                'id' => $c->id,
                'contract_type' => $c->contract_type?->value,
                'contract_number' => $c->contract_number,
                'start_date' => $c->start_date?->format('Y-m-d'),
                'end_date' => $c->end_date?->format('Y-m-d'),
                'notes' => $c->notes,
                'is_active' => $c->is_active,
                'created_by_name' => $c->creator?->name,
            ]),
            'placementOptions' => $user->role->canManageEmployees() ? $this->formOptions($employee->id) : null,
            'isOwnProfile' => (int) $user->employee_id === (int) $employee->id,
        ]);
    }

    public function myProfile(Request $request): Response|RedirectResponse
    {
        $user = $request->user();

        if (! $user->employee_id) {
            return redirect()->route('dashboard')
                ->with('warning', 'Akun Anda belum terhubung dengan data kepegawaian.');
        }

        $employee = Employee::findOrFail($user->employee_id);

        return $this->show($request, $employee);
    }

    public function edit(Request $request, Employee $employee): Response
    {
        Gate::authorize('update', $employee);
        $user = $request->user();

        $employee->load(['department:id,code,name', 'position:id,code,name']);

        return Inertia::render('Employees/Form', [
            'employee' => $employee->toSafeArray($user, true),
            'options' => $this->formOptions($employee->id),
        ]);
    }

    public function update(Request $request, Employee $employee): RedirectResponse
    {
        Gate::authorize('update', $employee);
        $user = $request->user();

        $validated = $request->validate([
            'employee_number' => ['required', 'string', 'max:50', Rule::unique('employees', 'employee_number')->ignore($employee->id)],
            'full_name' => ['required', 'string', 'max:150'],
            'email' => ['nullable', 'email', 'max:150', Rule::unique('employees', 'email')->ignore($employee->id)],
            'phone' => ['nullable', 'string', 'max:40'],
            'birth_date' => ['nullable', 'date', 'before:today'],
            'address' => ['nullable', 'string', 'max:1000'],
            'join_date' => ['required', 'date'],
            'status' => ['required', Rule::in(EmployeeStatus::values())],
            'contract_type' => ['required', Rule::in(ContractType::values())],
            'contract_start_date' => ['required', 'date'],
            'contract_end_date' => ['nullable', 'date', 'after_or_equal:contract_start_date'],
            'department_id' => ['required', 'exists:departments,id'],
            'position_id' => ['required', 'exists:positions,id'],
            'direct_supervisor_id' => ['nullable', 'exists:employees,id', Rule::notIn([$employee->id])],

            'nik_ktp' => ['nullable', 'string', 'max:32'],
            'npwp' => ['nullable', 'string', 'max:32'],
            'bpjs_number' => ['nullable', 'string', 'max:32'],
            'bank_name' => ['nullable', 'string', 'max:80'],
            'bank_account_name' => ['nullable', 'string', 'max:150'],
            'bank_account_number' => ['nullable', 'string', 'max:50'],
        ], [
            'contract_end_date.after_or_equal' => 'Tanggal berakhir kontrak tidak boleh sebelum tanggal mulai kontrak.',
            'direct_supervisor_id.not_in' => 'Karyawan tidak dapat menjadi atasan langsung bagi dirinya sendiri.',
        ]);

        $oldSnapshot = $employee->toAuditSnapshot();

        $employee->update([
            ...$validated,
            'employee_number' => strtoupper(trim($validated['employee_number'])),
            'full_name' => trim($validated['full_name']),
        ]);

        AuditLogger::log(
            action: 'updated',
            auditable: $employee,
            oldValues: $oldSnapshot,
            newValues: $employee->fresh()->toAuditSnapshot(),
            description: "Memperbarui data karyawan {$employee->full_name} ({$employee->employee_number})",
            actor: $user,
        );

        return redirect()->route('employees.show', $employee)
            ->with('success', "Data karyawan {$employee->full_name} berhasil diperbarui.");
    }

    public function destroy(Request $request, Employee $employee): RedirectResponse
    {
        Gate::authorize('delete', $employee);
        $user = $request->user();

        DB::transaction(function () use ($employee, $user) {
            $oldSnapshot = $employee->toAuditSnapshot();

            // Tutup penempatan aktif tanpa menghapus riwayat
            $activePlacement = $employee->activePlacement;
            if ($activePlacement) {
                $today = now()->format('Y-m-d');
                $endDate = $activePlacement->start_date && $activePlacement->start_date->format('Y-m-d') > $today
                    ? $activePlacement->start_date->format('Y-m-d')
                    : $today;

                $activePlacement->update([
                    'end_date' => $endDate,
                    'is_active' => false,
                ]);
            }

            $employee->update(['status' => EmployeeStatus::NONAKTIF]);
            $employee->delete();

            AuditLogger::log(
                action: 'deleted',
                auditable: $employee,
                oldValues: $oldSnapshot,
                newValues: ['status' => EmployeeStatus::NONAKTIF->value, 'soft_deleted' => true],
                description: "Menonaktifkan karyawan (soft delete) {$employee->full_name} ({$employee->employee_number})",
                actor: $user,
            );
        });

        return redirect()->route('employees.index')
            ->with('success', "Karyawan {$employee->full_name} telah dinonaktifkan (riwayat tetap tersimpan).");
    }

    public function mutate(Request $request, Employee $employee): RedirectResponse
    {
        Gate::authorize('mutate', $employee);

        $validated = $request->validate([
            'office_id' => ['required', 'exists:offices,id'],
            'region_id' => ['required', 'exists:regions,id'],
            'site_id' => ['nullable', 'exists:sites,id'],
            'department_id' => ['required', 'exists:departments,id'],
            'position_id' => ['required', 'exists:positions,id'],
            'direct_supervisor_id' => ['nullable', 'exists:employees,id'],
            'start_date' => ['required', 'date'],
            'change_type' => ['required', Rule::in(PlacementChangeType::values())],
            'reason' => ['nullable', 'string', 'max:500'],
        ], [
            'office_id.required' => 'Kantor wajib dipilih.',
            'region_id.required' => 'Wilayah wajib dipilih.',
            'start_date.required' => 'Tanggal mulai berlaku wajib diisi.',
        ]);

        $this->placementService->assignOrMutate($employee, $validated, $request->user());

        return back()->with('success', "Riwayat penempatan karyawan {$employee->full_name} berhasil diperbarui.");
    }

    public function storeContract(Request $request, Employee $employee): RedirectResponse
    {
        Gate::authorize('update', $employee);
        $user = $request->user();

        $validated = $request->validate([
            'contract_type' => ['required', Rule::in(ContractType::values())],
            'contract_number' => ['nullable', 'string', 'max:80'],
            'start_date' => ['required', 'date'],
            'end_date' => ['nullable', 'date', 'after_or_equal:start_date'],
            'notes' => ['nullable', 'string', 'max:500'],
        ], [
            'end_date.after_or_equal' => 'Tanggal berakhir kontrak tidak boleh sebelum tanggal mulai kontrak.',
        ]);

        DB::transaction(function () use ($employee, $validated, $user) {
            $oldContract = EmployeeContract::where('employee_id', $employee->id)
                ->where('is_active', true)
                ->lockForUpdate()
                ->first();

            $oldValues = null;

            if ($oldContract) {
                $oldValues = [
                    'contract_type' => $oldContract->contract_type?->value,
                    'contract_number' => $oldContract->contract_number,
                    'start_date' => $oldContract->start_date?->format('Y-m-d'),
                    'end_date' => $oldContract->end_date?->format('Y-m-d'),
                    'is_active' => false,
                ];
                $oldContract->update(['is_active' => false]);
            }

            $newContract = EmployeeContract::create([
                'employee_id' => $employee->id,
                'contract_type' => $validated['contract_type'],
                'contract_number' => $validated['contract_number'] ?? null,
                'start_date' => $validated['start_date'],
                'end_date' => $validated['end_date'] ?? null,
                'notes' => $validated['notes'] ?? null,
                'is_active' => true,
                'created_by' => $user->id,
            ]);

            $employee->update([
                'contract_type' => $validated['contract_type'],
                'contract_start_date' => $validated['start_date'],
                'contract_end_date' => $validated['end_date'] ?? null,
            ]);

            AuditLogger::log(
                action: 'contract_added',
                auditable: $employee,
                oldValues: $oldValues,
                newValues: [
                    'contract_type' => $newContract->contract_type?->value,
                    'contract_number' => $newContract->contract_number,
                    'start_date' => $newContract->start_date?->format('Y-m-d'),
                    'end_date' => $newContract->end_date?->format('Y-m-d'),
                    'is_active' => true,
                ],
                description: "Menambahkan riwayat kontrak baru ({$newContract->contract_type->value}) untuk {$employee->full_name}",
                actor: $user,
            );
        });

        return back()->with('success', 'Riwayat kontrak baru berhasil ditambahkan tanpa menimpa kontrak lama.');
    }

    private function formOptions(?int $excludeEmployeeId = null): array
    {
        return [
            'offices' => Office::orderBy('name')->get(['id', 'code', 'name']),
            'regions' => Region::orderBy('name')->get(['id', 'office_id', 'code', 'name']),
            'sites' => Site::orderBy('name')->get(['id', 'region_id', 'code', 'name']),
            'departments' => Department::orderBy('name')->get(['id', 'code', 'name']),
            'positions' => Position::orderBy('level')->orderBy('name')->get(['id', 'department_id', 'code', 'name', 'level']),
            'supervisors' => Employee::where('status', EmployeeStatus::AKTIF->value)
                ->when($excludeEmployeeId, fn ($q) => $q->where('id', '!=', $excludeEmployeeId))
                ->orderBy('full_name')
                ->get(['id', 'employee_number', 'full_name']),
            'statuses' => EmployeeStatus::options(),
            'contract_types' => ContractType::options(),
            'change_types' => array_values(array_filter(
                PlacementChangeType::options(),
                fn ($opt) => $opt['value'] !== PlacementChangeType::AWAL->value,
            )),
        ];
    }
}
