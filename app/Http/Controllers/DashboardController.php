<?php

namespace App\Http\Controllers;

use App\Enums\EmployeeStatus;
use App\Enums\UserRole;
use App\Models\Employee;
use App\Models\Office;
use App\Models\Region;
use App\Models\Site;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    public function __invoke(Request $request): Response
    {
        $user = $request->user();

        if ($user->hasRole(UserRole::KARYAWAN)) {
            $employee = $user->employee_id
                ? Employee::with([
                    'department:id,code,name',
                    'position:id,code,name',
                    'directSupervisor:id,employee_number,full_name',
                    'activePlacement.office:id,code,name',
                    'activePlacement.region:id,code,name',
                    'activePlacement.site:id,code,name',
                ])->find($user->employee_id)
                : null;

            $todaySummary = null;
            if ($employee) {
                $today = now('Asia/Jakarta')->toDateString();
                $todayRecords = \App\Models\AttendanceRecord::where('employee_id', $employee->id)
                    ->where('work_date', $today)
                    ->orderBy('client_recorded_at')
                    ->get();

                $clockIn = $todayRecords->firstWhere('type', 'clock_in');
                $clockOut = $todayRecords->firstWhere('type', 'clock_out');

                $leaveBalance = \App\Models\LeaveBalance::where('employee_id', $employee->id)
                    ->where('year', (int) now('Asia/Jakarta')->year)
                    ->first();

                $latestPayslip = \App\Models\PayrollItem::with('period')
                    ->where('employee_id', $employee->id)
                    ->whereHas('period', fn ($q) => $q->where('status', 'terkunci'))
                    ->orderByDesc('id')
                    ->first();

                $pendingLeaves = \App\Models\LeaveRequest::where('employee_id', $employee->id)
                    ->whereIn('status', ['menunggu_supervisor', 'menunggu_hr'])
                    ->count();

                $todaySummary = [
                    'today' => $today,
                    'clock_in_at' => $clockIn?->client_recorded_at?->timezone('Asia/Jakarta')->format('H:i'),
                    'clock_out_at' => $clockOut?->client_recorded_at?->timezone('Asia/Jakarta')->format('H:i'),
                    'leave_available_days' => $leaveBalance ? $leaveBalance->availableDays() : null,
                    'pending_leaves_count' => $pendingLeaves,
                    'latest_payslip_month' => $latestPayslip?->period?->period_month,
                    'latest_payslip_net_idr' => $latestPayslip?->net_pay_idr,
                ];
            }

            return Inertia::render('Dashboard/Employee', [
                'employee' => $employee?->toSafeArray($user, true),
                'summary' => $todaySummary,
            ]);
        }

        $isGlobal = $user->role->hasGlobalVisibility();
        $visibleEmployeesQuery = Employee::query()->visibleTo($user);

        $activeEmployeesCount = (clone $visibleEmployeesQuery)
            ->where('status', EmployeeStatus::AKTIF->value)
            ->count();

        if ($isGlobal) {
            $siteCount = Site::where('is_active', true)->count();
            $officeCount = Office::where('is_active', true)->count();
            $regionCount = Region::where('is_active', true)->count();
            $unplacedEmployeesCount = Employee::where('status', EmployeeStatus::AKTIF->value)
                ->whereDoesntHave('activePlacement')
                ->count();
            $unplacedEmployees = Employee::query()
                ->with(['department:id,name', 'position:id,name'])
                ->where('status', EmployeeStatus::AKTIF->value)
                ->whereDoesntHave('activePlacement')
                ->orderBy('join_date')
                ->limit(8)
                ->get()
                ->map(fn (Employee $emp) => [
                    'id' => $emp->id,
                    'employee_number' => $emp->employee_number,
                    'full_name' => $emp->full_name,
                    'department_name' => $emp->department?->name,
                    'position_name' => $emp->position?->name,
                    'join_date' => $emp->join_date?->format('Y-m-d'),
                ]);
        } else {
            $visibleSiteIds = $user->effectiveVisibleSiteIds();
            $siteCount = empty($visibleSiteIds) ? 0 : Site::whereIn('id', $visibleSiteIds)->where('is_active', true)->count();
            $officeCount = Office::whereHas('regions.sites', fn ($q) => $q->whereIn('id', empty($visibleSiteIds) ? [0] : $visibleSiteIds))->count();
            $regionCount = Region::whereHas('sites', fn ($q) => $q->whereIn('id', empty($visibleSiteIds) ? [0] : $visibleSiteIds))->count();
            $unplacedEmployeesCount = 0;
            $unplacedEmployees = collect();
        }

        $today = now()->toDateString();
        $in30Days = now()->addDays(30)->toDateString();

        $expiringContracts = (clone $visibleEmployeesQuery)
            ->with(['activePlacement.office:id,name', 'activePlacement.region:id,name', 'activePlacement.site:id,name', 'position:id,name'])
            ->where('status', EmployeeStatus::AKTIF->value)
            ->whereNotNull('contract_end_date')
            ->whereBetween('contract_end_date', [$today, $in30Days])
            ->orderBy('contract_end_date')
            ->get()
            ->map(fn (Employee $emp) => [
                'id' => $emp->id,
                'employee_number' => $emp->employee_number,
                'full_name' => $emp->full_name,
                'position_name' => $emp->position?->name,
                'contract_type' => $emp->contract_type?->value,
                'contract_end_date' => $emp->contract_end_date?->format('Y-m-d'),
                'days_remaining' => (int) now()->startOfDay()->diffInDays($emp->contract_end_date, false),
                'office_name' => $emp->activePlacement?->office?->name,
                'region_name' => $emp->activePlacement?->region?->name,
                'site_name' => $emp->activePlacement?->site?->name,
            ]);

        // Distribusi karyawan aktif per kantor & wilayah (mengikuti scope visibleTo)
        $visibleIdsSub = (clone $visibleEmployeesQuery)
            ->where('status', EmployeeStatus::AKTIF->value)
            ->select('id');

        $employeesByOffice = DB::table('employee_placements as ep')
            ->join('offices as o', 'o.id', '=', 'ep.office_id')
            ->where('ep.is_active', true)
            ->whereIn('ep.employee_id', $visibleIdsSub)
            ->groupBy('o.id', 'o.code', 'o.name')
            ->select('o.id', 'o.code', 'o.name', DB::raw('COUNT(DISTINCT ep.employee_id) as total'))
            ->orderByDesc('total')
            ->get();

        $employeesByRegion = DB::table('employee_placements as ep')
            ->join('regions as r', 'r.id', '=', 'ep.region_id')
            ->join('offices as o', 'o.id', '=', 'r.office_id')
            ->where('ep.is_active', true)
            ->whereIn('ep.employee_id', $visibleIdsSub)
            ->groupBy('r.id', 'r.code', 'r.name', 'o.name')
            ->select('r.id', 'r.code', 'r.name', 'o.name as office_name', DB::raw('COUNT(DISTINCT ep.employee_id) as total'))
            ->orderByDesc('total')
            ->get();

        return Inertia::render('Dashboard/Index', [
            'isGlobal' => $isGlobal,
            'stats' => [
                'active_employees' => $activeEmployeesCount,
                'active_sites' => $siteCount,
                'active_offices' => $officeCount,
                'active_regions' => $regionCount,
                'expiring_contracts' => $expiringContracts->count(),
                'unplaced_employees' => $unplacedEmployeesCount,
            ],
            'employeesByOffice' => $employeesByOffice,
            'employeesByRegion' => $employeesByRegion,
            'expiringContracts' => $expiringContracts,
            'unplacedEmployees' => $unplacedEmployees,
        ]);
    }
}
