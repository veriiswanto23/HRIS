<?php

namespace App\Http\Controllers;

use App\Enums\EmployeeStatus;
use App\Enums\UserRole;
use App\Models\Employee;
use App\Models\Roster;
use App\Models\Shift;
use App\Models\Site;
use App\Services\AttendanceService;
use App\Services\AuditLogger;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class RosterController extends Controller
{
    public function __construct(
        private readonly AttendanceService $attendanceService,
    ) {}

    public function index(Request $request): Response
    {
        $user = $request->user();
        $viewMode = $request->string('view')->toString() === 'month' ? 'month' : 'week';
        $monthInput = $request->string('month')->toString();
        $month = preg_match('/^\d{4}-\d{2}$/', $monthInput) ? $monthInput : now('Asia/Jakarta')->format('Y-m');

        if ($viewMode === 'month') {
            $periodStart = Carbon::createFromFormat('Y-m-d', $month.'-01', 'Asia/Jakarta')->startOfDay();
            $periodEnd = $periodStart->copy()->endOfMonth()->startOfDay();
        } else {
            $weekStartInput = $request->string('week_start')->toString();
            $periodStart = $weekStartInput
                ? Carbon::parse($weekStartInput, 'Asia/Jakarta')->startOfWeek(Carbon::MONDAY)
                : now('Asia/Jakarta')->startOfWeek(Carbon::MONDAY);
            $periodEnd = $periodStart->copy()->endOfWeek(Carbon::SUNDAY);
            $month = $periodStart->format('Y-m');
        }

        $days = [];
        $cursor = $periodStart->copy();
        while ($cursor->lte($periodEnd)) {
            $days[] = [
                'date' => $cursor->toDateString(),
                'label' => $cursor->locale('id')->translatedFormat('D'),
                'day_num' => $cursor->format('j'),
                'month' => $cursor->locale('id')->translatedFormat('M'),
                'is_sunday' => $cursor->dayOfWeekIso === 7,
            ];
            $cursor->addDay();
        }

        $siteId = $request->integer('site_id') ?: null;

        // Karyawan hanya melihat jadwalnya sendiri
        $employeesQuery = Employee::query()
            ->visibleTo($user)
            ->where('status', EmployeeStatus::AKTIF->value)
            ->with(['position:id,name', 'activePlacement.site:id,code,name,schedule_type'])
            ->when($siteId, fn ($q) => $q->whereHas('activePlacement', fn ($pq) => $pq->where('site_id', $siteId)))
            ->orderBy('full_name');

        $employees = $employeesQuery->get();

        $rosters = Roster::query()
            ->with('shift:id,code,name,start_time,end_time,is_overnight')
            ->whereIn('employee_id', $employees->pluck('id'))
            ->whereBetween('work_date', [$periodStart->toDateString(), $periodEnd->toDateString()])
            ->get()
            ->groupBy('employee_id');

        $grid = $employees->map(function (Employee $emp) use ($rosters, $days) {
            $empRosters = ($rosters->get($emp->id) ?? collect())->keyBy(fn (Roster $r) => $r->work_date->format('Y-m-d'));

            $cells = [];
            foreach ($days as $day) {
                /** @var Roster|null $r */
                $r = $empRosters->get($day['date']);
                $cells[$day['date']] = $r ? [
                    'id' => $r->id,
                    'shift_id' => $r->shift_id,
                    'shift_code' => $r->shift?->code,
                    'shift_name' => $r->shift?->name,
                    'start_time' => $r->shift ? substr($r->shift->start_time, 0, 5) : null,
                    'end_time' => $r->shift ? substr($r->shift->end_time, 0, 5) : null,
                    'is_overnight' => (bool) $r->shift?->is_overnight,
                    'is_day_off' => $r->is_day_off,
                    'notes' => $r->notes,
                ] : null;
            }

            return [
                'employee_id' => $emp->id,
                'employee_number' => $emp->employee_number,
                'full_name' => $emp->full_name,
                'position_name' => $emp->position?->name,
                'site_id' => $emp->activePlacement?->site_id,
                'site_name' => $emp->activePlacement?->site?->name ?? 'Kantor Pusat',
                'site_schedule_type' => $emp->activePlacement?->site?->schedule_type ?? 'non_shift',
                'cells' => $cells,
            ];
        })->values();

        $sitesQuery = Site::orderBy('name');
        $shiftsQuery = Shift::where('is_active', true)->orderByRaw('site_id IS NULL')->orderBy('start_time');

        if ($user->role->isScopedSupervisor()) {
            $visibleSiteIds = $user->effectiveVisibleSiteIds();
            $sitesQuery->whereIn('id', empty($visibleSiteIds) ? [0] : $visibleSiteIds);
            $shiftsQuery->where(function ($q) use ($visibleSiteIds) {
                $q->whereNull('site_id');
                if (! empty($visibleSiteIds)) {
                    $q->orWhereIn('site_id', $visibleSiteIds);
                }
            });
        }

        return Inertia::render('Attendance/Rosters', [
            'viewMode' => $viewMode,
            'month' => $month,
            'weekStart' => $periodStart->toDateString(),
            'weekEnd' => $periodEnd->toDateString(),
            'days' => $days,
            'grid' => $grid,
            'sites' => $user->role->isFieldEmployee() ? [] : $sitesQuery->get(['id', 'code', 'name', 'schedule_type']),
            'shifts' => $shiftsQuery->get(['id', 'site_id', 'code', 'name', 'start_time', 'end_time', 'is_overnight', 'working_days']),
            'filters' => [
                'site_id' => $siteId,
            ],
            'canManage' => $user->hasRole(UserRole::SUPER_ADMIN, UserRole::HR, UserRole::CONTROL_ROOM, UserRole::COMMAND_CENTER),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user->hasRole(UserRole::SUPER_ADMIN, UserRole::HR, UserRole::CONTROL_ROOM, UserRole::COMMAND_CENTER), 403);

        $validated = $request->validate([
            'employee_id' => ['required', 'exists:employees,id'],
            'work_date' => ['required', 'date'],
            'is_day_off' => ['boolean'],
            'shift_id' => ['nullable', 'required_if:is_day_off,false', 'exists:shifts,id'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        // Pastikan supervisor hanya mengubah karyawan di cakupannya
        $employee = Employee::visibleTo($user)->find($validated['employee_id']);
        abort_unless($employee !== null, 403, 'Karyawan berada di luar cakupan wilayah/site Anda.');

        $placement = $this->attendanceService->activePlacementOnDate($employee->id, $validated['work_date']);
        $isDayOff = (bool) ($validated['is_day_off'] ?? false);

        $roster = Roster::updateOrCreate(
            ['employee_id' => $employee->id, 'work_date' => $validated['work_date']],
            [
                'site_id' => $placement?->site_id,
                'shift_id' => $isDayOff ? null : $validated['shift_id'],
                'is_day_off' => $isDayOff,
                'notes' => $validated['notes'] ?? null,
                'created_by' => $user->id,
            ],
        );

        $this->attendanceService->recalculateDailySummary($employee->id, $validated['work_date']);

        AuditLogger::log(
            action: 'roster_updated',
            auditable: $roster,
            newValues: [
                'employee_id' => $employee->id,
                'work_date' => $validated['work_date'],
                'shift_id' => $roster->shift_id,
                'is_day_off' => $roster->is_day_off,
            ],
            description: "Mengatur jadwal {$employee->full_name} tanggal {$validated['work_date']}",
            actor: $user,
        );

        return back()->with('success', "Jadwal {$employee->full_name} tanggal {$validated['work_date']} disimpan.");
    }

    /**
     * Isi otomatis jadwal kosong untuk rentang tanggal (mingguan/bulanan) sesuai hari kerja shift.
     * Sangat praktis untuk site Non-Shift (Reguler Sen–Jum) maupun pola awal shift site.
     */
    public function fillSchedule(Request $request): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user->hasRole(UserRole::SUPER_ADMIN, UserRole::HR, UserRole::CONTROL_ROOM, UserRole::COMMAND_CENTER), 403);

        $validated = $request->validate([
            'start_date' => ['required', 'date'],
            'end_date' => ['required', 'date', 'after_or_equal:start_date'],
            'shift_id' => ['required', 'exists:shifts,id'],
            'site_id' => ['nullable', 'exists:sites,id'],
        ]);

        $start = Carbon::parse($validated['start_date'], 'Asia/Jakarta')->startOfDay();
        $end = Carbon::parse($validated['end_date'], 'Asia/Jakarta')->startOfDay();
        abort_if($start->diffInDays($end) > 62, 422, 'Rentang pengisian otomatis maksimal 62 hari.');

        $shift = Shift::findOrFail($validated['shift_id']);
        $workingDays = array_map('intval', $shift->working_days ?: [1, 2, 3, 4, 5]);

        $employees = Employee::visibleTo($user)
            ->where('status', EmployeeStatus::AKTIF->value)
            ->when($validated['site_id'] ?? null, fn ($q, $siteId) => $q->whereHas('activePlacement', fn ($pq) => $pq->where('site_id', $siteId)))
            ->get();

        if ($employees->isEmpty()) {
            return back()->with('warning', 'Tidak ada karyawan aktif yang cocok untuk diisi jadwal.');
        }

        $created = 0;

        DB::transaction(function () use ($employees, $start, $end, $shift, $workingDays, $user, &$created) {
            foreach ($employees as $emp) {
                $cursor = $start->copy();
                while ($cursor->lte($end)) {
                    $dateStr = $cursor->toDateString();
                    $exists = Roster::where('employee_id', $emp->id)->where('work_date', $dateStr)->exists();

                    if (! $exists) {
                        $placement = $this->attendanceService->activePlacementOnDate($emp->id, $dateStr);
                        $isDayOff = ! in_array($cursor->dayOfWeekIso, $workingDays, true);

                        Roster::create([
                            'employee_id' => $emp->id,
                            'site_id' => $placement?->site_id,
                            'shift_id' => $isDayOff ? null : $shift->id,
                            'work_date' => $dateStr,
                            'is_day_off' => $isDayOff,
                            'notes' => "Diisi pola {$shift->code}",
                            'created_by' => $user->id,
                        ]);

                        $this->attendanceService->recalculateDailySummary($emp->id, $dateStr);
                        $created++;
                    }

                    $cursor->addDay();
                }
            }
        });

        AuditLogger::log(
            action: 'roster_bulk_filled',
            auditable: 'Roster',
            newValues: [
                'start_date' => $start->toDateString(),
                'end_date' => $end->toDateString(),
                'shift_id' => $shift->id,
                'shift_code' => $shift->code,
                'site_id' => $validated['site_id'] ?? null,
                'created_count' => $created,
            ],
            description: "Mengisi otomatis {$created} sel jadwal kosong dengan pola {$shift->code}",
            actor: $user,
        );

        if ($created === 0) {
            return back()->with('warning', 'Seluruh jadwal pada rentang tanggal tersebut sudah terisi (tidak ada sel yang ditimpa).');
        }

        return back()->with('success', "Berhasil mengisi {$created} jadwal kosong dengan pola {$shift->code} ({$shift->name}).");
    }

    public function copyPreviousWeek(Request $request): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user->hasRole(UserRole::SUPER_ADMIN, UserRole::HR, UserRole::CONTROL_ROOM, UserRole::COMMAND_CENTER), 403);

        $validated = $request->validate([
            'target_week_start' => ['required', 'date'],
            'site_id' => ['nullable', 'exists:sites,id'],
        ]);

        $targetStart = Carbon::parse($validated['target_week_start'], 'Asia/Jakarta')->startOfWeek(Carbon::MONDAY);
        $prevStart = $targetStart->copy()->subWeek();
        $prevEnd = $prevStart->copy()->endOfWeek(Carbon::SUNDAY);

        $employees = Employee::visibleTo($user)
            ->where('status', EmployeeStatus::AKTIF->value)
            ->when($validated['site_id'] ?? null, fn ($q, $siteId) => $q->whereHas('activePlacement', fn ($pq) => $pq->where('site_id', $siteId)))
            ->pluck('id');

        $prevRosters = Roster::whereIn('employee_id', $employees)
            ->whereBetween('work_date', [$prevStart->toDateString(), $prevEnd->toDateString()])
            ->get();

        if ($prevRosters->isEmpty()) {
            return back()->with('warning', 'Tidak ada jadwal pada minggu sebelumnya untuk disalin.');
        }

        $copied = 0;

        DB::transaction(function () use ($prevRosters, $user, &$copied) {
            foreach ($prevRosters as $prev) {
                $newDate = $prev->work_date->copy()->addWeek()->toDateString();

                $exists = Roster::where('employee_id', $prev->employee_id)
                    ->where('work_date', $newDate)
                    ->exists();

                if ($exists) {
                    continue;
                }

                $placement = $this->attendanceService->activePlacementOnDate($prev->employee_id, $newDate);

                Roster::create([
                    'employee_id' => $prev->employee_id,
                    'site_id' => $placement?->site_id ?? $prev->site_id,
                    'shift_id' => $prev->shift_id,
                    'work_date' => $newDate,
                    'is_day_off' => $prev->is_day_off,
                    'notes' => 'Disalin dari minggu sebelumnya',
                    'created_by' => $user->id,
                ]);

                $this->attendanceService->recalculateDailySummary($prev->employee_id, $newDate);
                $copied++;
            }
        });

        AuditLogger::log(
            action: 'roster_copied',
            auditable: 'Roster',
            newValues: ['target_week_start' => $targetStart->toDateString(), 'copied_count' => $copied],
            description: "Menyalin {$copied} jadwal dari minggu sebelumnya ke minggu {$targetStart->toDateString()}",
            actor: $user,
        );

        return back()->with('success', "Berhasil menyalin {$copied} jadwal dari minggu sebelumnya.");
    }
}
