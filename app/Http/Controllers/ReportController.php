<?php

namespace App\Http\Controllers;

use App\Enums\UserRole;
use App\Models\Employee;
use App\Models\EmployeeTaxBpjsProfile;
use App\Models\Office;
use App\Models\PayrollItem;
use App\Models\PayrollPeriod;
use App\Models\Region;
use App\Models\Site;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ReportController extends Controller
{
    public function index(Request $request): Response
    {
        $user = $request->user();
        abort_unless($user->canAccessModule('reports'), 403);

        $periodMonth = $request->string('period')->toString() ?: PayrollPeriod::orderByDesc('period_month')->value('period_month') ?? now('Asia/Jakarta')->format('Y-m');
        $canViewPayroll = $user->canAccessModule('payroll');

        $headcountBySite = DB::table('sites as s')
            ->leftJoin('regions as r', 'r.id', '=', 's.region_id')
            ->leftJoin('offices as o', 'o.id', '=', 'r.office_id')
            ->leftJoin('employee_placements as ep', fn ($j) => $j->on('ep.site_id', '=', 's.id')->where('ep.is_active', true))
            ->when($user->hasRole(UserRole::SUPERVISOR), fn ($q) => $q->whereIn('s.id', $user->effectiveVisibleSiteIds() ?: [0]))
            ->groupBy('s.id', 's.code', 's.name', 'r.name', 'o.name')
            ->select('s.id', 's.code', 's.name', 'r.name as region_name', 'o.name as office_name', DB::raw('COUNT(DISTINCT ep.employee_id) as headcount'))
            ->orderBy('s.name')
            ->get();

        $expiringContracts = Employee::visibleTo($user)
            ->with('activePlacement.site:id,name')
            ->where('status', 'aktif')
            ->whereNotNull('contract_end_date')
            ->whereBetween('contract_end_date', [now()->toDateString(), now()->addDays(60)->toDateString()])
            ->orderBy('contract_end_date')
            ->get()
            ->map(fn ($e) => [
                'employee_number' => $e->employee_number,
                'full_name' => $e->full_name,
                'site_name' => $e->activePlacement?->site?->name ?? 'Kantor Pusat',
                'contract_end_date' => $e->contract_end_date?->format('Y-m-d'),
            ]);

        $inactiveBpjs = [];
        $payrollBySite = [];
        $bpjsTaxSummary = null;

        if ($canViewPayroll) {
            $inactiveIds = EmployeeTaxBpjsProfile::where('is_active', true)
                ->where(fn ($q) => $q->where('bpjs_kes_active', false)->orWhere('bpjs_tk_active', false))
                ->pluck('employee_id');

            $inactiveBpjs = Employee::whereIn('id', $inactiveIds)
                ->with('activePlacement.site:id,name')
                ->where('status', 'aktif')
                ->get()
                ->map(fn ($e) => [
                    'employee_number' => $e->employee_number,
                    'full_name' => $e->full_name,
                    'site_name' => $e->activePlacement?->site?->name ?? 'Kantor Pusat',
                ]);

            $period = PayrollPeriod::where('period_month', $periodMonth)->first();
            if ($period) {
                $items = PayrollItem::with(['office:id,name', 'region:id,name', 'site:id,name'])
                    ->where('payroll_period_id', $period->id)
                    ->get();

                $payrollBySite = $items->groupBy(fn ($i) => $i->site?->name ?? 'Kantor Pusat')
                    ->map(fn ($grp, $siteName) => [
                        'site_name' => $siteName,
                        'count' => $grp->count(),
                        'total_gross_idr' => $grp->sum('gross_income_idr'),
                        'total_net_pay_idr' => $grp->sum('net_pay_idr'),
                        'total_company_cost_idr' => $grp->sum('total_company_cost_idr'),
                    ])->values();

                $bpjsTaxSummary = [
                    'period_month' => $periodMonth,
                    'bpjs_kes_emp_idr' => $items->sum('bpjs_kes_emp_idr'),
                    'bpjs_kes_comp_idr' => $items->sum('bpjs_kes_comp_idr'),
                    'bpjs_jht_emp_idr' => $items->sum('bpjs_jht_emp_idr'),
                    'bpjs_jht_comp_idr' => $items->sum('bpjs_jht_comp_idr'),
                    'bpjs_jp_emp_idr' => $items->sum('bpjs_jp_emp_idr'),
                    'bpjs_jp_comp_idr' => $items->sum('bpjs_jp_comp_idr'),
                    'bpjs_jkk_comp_idr' => $items->sum('bpjs_jkk_comp_idr'),
                    'bpjs_jkm_comp_idr' => $items->sum('bpjs_jkm_comp_idr'),
                    'pph21_idr' => $items->sum('pph21_idr'),
                ];
            }
        }

        $turnoverByRegion = DB::table('regions as r')
            ->leftJoin('employee_placements as ep', fn ($j) => $j->on('ep.region_id', '=', 'r.id')->where('ep.is_active', true))
            ->leftJoin('employees as e', 'e.id', '=', 'ep.employee_id')
            ->groupBy('r.id', 'r.name')
            ->select(
                'r.name',
                DB::raw("COUNT(CASE WHEN e.status = 'aktif' THEN 1 END) as aktif"),
                DB::raw("COUNT(CASE WHEN e.status IN ('resign', 'nonaktif', 'habis_kontrak') THEN 1 END) as keluar"),
            )
            ->orderBy('r.name')
            ->get();

        return Inertia::render('Reports/Index', [
            'periodMonth' => $periodMonth,
            'periods' => PayrollPeriod::orderByDesc('period_month')->pluck('period_month'),
            'canViewPayroll' => $canViewPayroll,
            'headcountBySite' => $headcountBySite,
            'expiringContracts' => $expiringContracts,
            'inactiveBpjs' => $inactiveBpjs,
            'payrollBySite' => $payrollBySite,
            'bpjsTaxSummary' => $bpjsTaxSummary,
            'turnoverByRegion' => $turnoverByRegion,
            'offices' => Office::orderBy('name')->get(['id', 'name']),
            'regions' => Region::orderBy('name')->get(['id', 'name']),
            'sites' => Site::orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function exportHeadcount(Request $request, string $format): StreamedResponse|HttpResponse
    {
        abort_unless($request->user()->canAccessModule('reports'), 403);

        $rows = DB::table('sites as s')
            ->leftJoin('regions as r', 'r.id', '=', 's.region_id')
            ->leftJoin('offices as o', 'o.id', '=', 'r.office_id')
            ->leftJoin('employee_placements as ep', fn ($j) => $j->on('ep.site_id', '=', 's.id')->where('ep.is_active', true))
            ->when($request->user()->hasRole(UserRole::SUPERVISOR), fn ($q) => $q->whereIn('s.id', $request->user()->effectiveVisibleSiteIds() ?: [0]))
            ->groupBy('s.id', 's.code', 's.name', 'r.name', 'o.name')
            ->select('s.code', 's.name', 'r.name as region_name', 'o.name as office_name', DB::raw('COUNT(DISTINCT ep.employee_id) as headcount'))
            ->orderBy('s.name')
            ->get()
            ->map(fn ($r) => [$r->code, $r->name, $r->region_name, $r->office_name, (int) $r->headcount])
            ->all();

        $headers = ['Kode Site', 'Nama Site', 'Wilayah', 'Kantor', 'Headcount Aktif'];

        if ($format === 'pdf') {
            $pdf = Pdf::loadView('pdf.report', [
                'title' => 'Laporan Headcount per Site',
                'subtitle' => 'Data penempatan aktif saat ini',
                'headers' => $headers,
                'rows' => $rows,
                'company' => \App\Models\CompanySetting::current(),
            ])->setPaper('a4', 'landscape');

            return $pdf->download('laporan-headcount-site.pdf');
        }

        $spreadsheet = new Spreadsheet;
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->fromArray($headers, null, 'A1');
        $sheet->fromArray($rows, null, 'A2');

        return response()->streamDownload(function () use ($spreadsheet) {
            (new Xlsx($spreadsheet))->save('php://output');
        }, 'laporan-headcount-site.xlsx', [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ]);
    }
}
