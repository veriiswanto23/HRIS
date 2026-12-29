<?php

namespace App\Http\Controllers;

use App\Enums\EmployeeStatus;
use App\Enums\UserRole;
use App\Models\AttendanceDailySummary;
use App\Models\AttendanceRecord;
use App\Models\Employee;
use App\Models\Office;
use App\Models\Region;
use App\Models\Roster;
use App\Models\Site;
use App\Services\AttendanceExportService;
use App\Services\AttendanceService;
use App\Services\AuditLogger;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AttendanceController extends Controller
{
    public function __construct(
        private readonly AttendanceService $attendanceService,
        private readonly AttendanceExportService $exportService,
    ) {}

    /**
     * Halaman Absensi Mandiri (mobile-first PWA dengan dukungan offline IndexedDB).
     */
    public function selfService(Request $request): Response
    {
        $user = $request->user();
        $employee = $user->employee_id
            ? Employee::with(['position:id,name', 'department:id,name'])->find($user->employee_id)
            : null;

        $today = now(AttendanceService::TIMEZONE)->toDateString();
        $yesterday = now(AttendanceService::TIMEZONE)->subDay()->toDateString();

        $placement = $employee ? $this->attendanceService->activePlacementOnDate($employee->id, $today) : null;
        $todayRoster = $employee
            ? Roster::with(['shift', 'site'])->where('employee_id', $employee->id)->where('work_date', $today)->first()
            : null;
        $yesterdayRoster = $employee
            ? Roster::with(['shift'])->where('employee_id', $employee->id)->where('work_date', $yesterday)->first()
            : null;

        $activeSite = $todayRoster?->site ?? $placement?->site;

        // Tentukan apakah ada shift malam kemarin yang masih menunggu absen pulang
        $openOvernightClockIn = null;
        if ($employee && $yesterdayRoster?->shift?->is_overnight) {
            $yClockIn = AttendanceRecord::where('employee_id', $employee->id)
                ->where('work_date', $yesterday)
                ->where('type', 'clock_in')
                ->where('status', '!=', 'ditolak')
                ->where('review_status', '!=', 'ditolak')
                ->first();
            $yClockOut = AttendanceRecord::where('employee_id', $employee->id)
                ->where('work_date', $yesterday)
                ->where('type', 'clock_out')
                ->where('status', '!=', 'ditolak')
                ->where('review_status', '!=', 'ditolak')
                ->exists();

            if ($yClockIn && ! $yClockOut) {
                $openOvernightClockIn = [
                    'work_date' => $yesterday,
                    'clock_in_at' => $yClockIn->client_recorded_at->timezone(AttendanceService::TIMEZONE)->format('d/m/Y H:i'),
                    'shift_name' => $yesterdayRoster->shift->name,
                ];
            }
        }

        $todayRecords = $employee
            ? AttendanceRecord::where('employee_id', $employee->id)
                ->where('work_date', $today)
                ->where('status', '!=', 'ditolak')
                ->where('review_status', '!=', 'ditolak')
                ->orderBy('client_recorded_at')
                ->get()
                ->map(fn (AttendanceRecord $r) => $this->formatRecordForViewer($r))
            : collect();

        $recentRecords = $employee
            ? AttendanceRecord::where('employee_id', $employee->id)
                ->orderByDesc('client_recorded_at')
                ->limit(10)
                ->get()
                ->map(fn (AttendanceRecord $r) => $this->formatRecordForViewer($r))
            : collect();

        return Inertia::render('Attendance/Clock', [
            'today' => $today,
            'employee' => $employee ? [
                'id' => $employee->id,
                'employee_number' => $employee->employee_number,
                'full_name' => $employee->full_name,
                'position_name' => $employee->position?->name,
            ] : null,
            'activeSite' => $activeSite ? [
                'id' => $activeSite->id,
                'code' => $activeSite->code,
                'name' => $activeSite->name,
                'address' => $activeSite->address,
                'latitude' => (float) $activeSite->latitude,
                'longitude' => (float) $activeSite->longitude,
                'attendance_radius_meters' => (int) $activeSite->attendance_radius_meters,
            ] : null,
            'todayRoster' => $todayRoster ? [
                'id' => $todayRoster->id,
                'is_day_off' => $todayRoster->is_day_off,
                'shift_name' => $todayRoster->shift?->name,
                'shift_code' => $todayRoster->shift?->code,
                'start_time' => $todayRoster->shift ? substr($todayRoster->shift->start_time, 0, 5) : null,
                'end_time' => $todayRoster->shift ? substr($todayRoster->shift->end_time, 0, 5) : null,
                'late_tolerance_minutes' => $todayRoster->shift?->late_tolerance_minutes,
                'is_overnight' => (bool) $todayRoster->shift?->is_overnight,
            ] : null,
            'openOvernightClockIn' => $openOvernightClockIn,
            'todayRecords' => $todayRecords,
            'recentRecords' => $recentRecords,
        ]);
    }

    /**
     * Endpoint pencatatan absensi (online & sync offline) — mendukung respons JSON maupun redirect Inertia.
     */
    public function store(Request $request): JsonResponse|RedirectResponse
    {
        $user = $request->user();
        abort_unless($user->employee_id !== null, 403, 'Akun Anda belum terhubung dengan data karyawan.');

        // Karyawan dilarang absen untuk karyawan lain (abaikan employee_id dari client)
        if ($request->filled('employee_id') && (int) $request->input('employee_id') !== (int) $user->employee_id) {
            abort(403, 'Anda tidak dapat melakukan absensi untuk karyawan lain.');
        }

        $validated = $request->validate([
            'type' => ['required', 'in:clock_in,clock_out'],
            'client_uuid' => ['required', 'uuid'],
            'client_recorded_at' => ['nullable', 'date'],
            'recorded_offline' => ['boolean'],
            'latitude' => ['required', 'numeric', 'between:-90,90'],
            'longitude' => ['required', 'numeric', 'between:-180,180'],
            'accuracy_meters' => ['nullable', 'numeric', 'min:0'],
            'is_mock_location' => ['boolean'],
            'device_info' => ['nullable', 'string', 'max:250'],
            'selfie' => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:4096'],
        ], [
            'selfie.required' => 'Foto selfie wajib diambil saat absensi.',
            'selfie.image' => 'File selfie harus berupa gambar (JPG/PNG/WEBP).',
            'latitude.required' => 'Koordinat GPS wajib tersedia.',
            'longitude.required' => 'Koordinat GPS wajib tersedia.',
        ]);

        $employee = Employee::findOrFail($user->employee_id);

        try {
            $result = $this->attendanceService->record(
                $employee,
                $validated,
                $request->file('selfie'),
                $user,
            );
        } catch (ValidationException $e) {
            if ($request->expectsJson()) {
                return response()->json([
                    'message' => collect($e->errors())->flatten()->first() ?? 'Data absensi tidak valid.',
                    'errors' => $e->errors(),
                ], 422);
            }

            throw $e;
        }

        $record = $result['record'];
        $message = $result['already_synced']
            ? 'Absensi sudah tersinkron sebelumnya (tidak diduplikasi).'
            : ($record->status === 'di_luar_radius' || $record->fake_gps_suspected
                ? 'Absensi tersimpan dan ditandai untuk ditinjau HR/Supervisor.'
                : ($record->status === 'terlambat'
                    ? "Absensi masuk tercatat terlambat ({$record->late_minutes} menit)."
                    : 'Absensi berhasil tercatat tepat waktu.'));

        if ($request->expectsJson()) {
            return response()->json([
                'message' => $message,
                'already_synced' => $result['already_synced'],
                'record' => $this->formatRecordForViewer($record),
            ]);
        }

        return back()->with($record->review_status === 'menunggu_tinjauan' ? 'warning' : 'success', $message);
    }

    /**
     * Streaming selfie privat — hanya dapat dibuka pemilik, Supervisor cakupannya, HR, Finance, Super Admin.
     */
    public function selfie(Request $request, AttendanceRecord $record): StreamedResponse
    {
        Gate::authorize('viewRecord', $record);

        abort_unless(Storage::disk('local')->exists($record->selfie_path), 404, 'File selfie tidak ditemukan.');

        return Storage::disk('local')->response($record->selfie_path, null, [
            'Content-Type' => $record->selfie_mime ?: 'image/jpeg',
            'Cache-Control' => 'private, no-store, max-age=0',
        ]);
    }

    /**
     * Dashboard Kehadiran Real-Time per kantor, wilayah, dan site.
     */
    public function monitoring(Request $request): Response
    {
        $user = $request->user();
        abort_unless(! $user->role->isFieldEmployee(), 403);

        $date = $request->string('date')->toString() ?: now(AttendanceService::TIMEZONE)->toDateString();
        $officeId = $request->integer('office_id') ?: null;
        $regionId = $request->integer('region_id') ?: null;
        $siteId = $request->integer('site_id') ?: null;
        $reviewOnly = $request->boolean('review_only');

        $employees = Employee::query()
            ->visibleTo($user)
            ->where('status', EmployeeStatus::AKTIF->value)
            ->with(['position:id,name', 'activePlacement.office:id,name', 'activePlacement.region:id,name', 'activePlacement.site:id,name'])
            ->when($officeId, fn ($q) => $q->whereHas('activePlacement', fn ($pq) => $pq->where('office_id', $officeId)))
            ->when($regionId, fn ($q) => $q->whereHas('activePlacement', fn ($pq) => $pq->where('region_id', $regionId)))
            ->when($siteId, fn ($q) => $q->whereHas('activePlacement', fn ($pq) => $pq->where('site_id', $siteId)))
            ->orderBy('full_name')
            ->get();

        $empIds = $employees->pluck('id')->all();

        $rosters = Roster::with('shift:id,code,name,start_time,end_time,late_tolerance_minutes,is_overnight')
            ->whereIn('employee_id', $empIds)
            ->where('work_date', $date)
            ->get()
            ->keyBy('employee_id');

        $recordsByEmp = AttendanceRecord::whereIn('employee_id', $empIds)
            ->where('work_date', $date)
            ->orderBy('client_recorded_at')
            ->get()
            ->groupBy('employee_id');

        $summaries = AttendanceDailySummary::whereIn('employee_id', $empIds)
            ->where('work_date', $date)
            ->get()
            ->keyBy('employee_id');

        $counters = [
            'sudah_absen' => 0,
            'belum_absen' => 0,
            'terlambat' => 0,
            'alpha' => 0,
            'perlu_tinjauan' => 0,
        ];

        $rows = [];
        foreach ($employees as $emp) {
            /** @var Roster|null $roster */
            $roster = $rosters->get($emp->id);
            $empRecords = $recordsByEmp->get($emp->id) ?? collect();
            $clockIn = $empRecords->where('type', 'clock_in')->where('review_status', '!=', 'ditolak')->first();
            $clockOut = $empRecords->where('type', 'clock_out')->where('review_status', '!=', 'ditolak')->first();
            $summary = $summaries->get($emp->id);

            $needsReview = $empRecords->contains(fn (AttendanceRecord $r) => $r->review_status === 'menunggu_tinjauan');
            $isLate = ($clockIn && $clockIn->late_minutes > 0) || ($summary?->status === 'terlambat');
            $isScheduledWork = $roster && ! $roster->is_day_off;
            $today = now(AttendanceService::TIMEZONE)->toDateString();

            if ($clockIn) {
                $counters['sudah_absen']++;
                if ($isLate) {
                    $counters['terlambat']++;
                }
            } elseif ($isScheduledWork) {
                if ($date < $today) {
                    $counters['alpha']++;
                } else {
                    $counters['belum_absen']++;
                }
            }

            if ($needsReview) {
                $counters['perlu_tinjauan']++;
            }

            $dailyStatus = $summary?->status ?? (
                $clockIn ? ($isLate ? 'terlambat' : 'hadir') : ($roster?->is_day_off ? 'libur' : ($isScheduledWork ? ($date < $today ? 'alpha' : 'belum_absen') : 'tanpa_jadwal'))
            );

            if ($reviewOnly && ! $needsReview) {
                continue;
            }

            $rows[] = [
                'employee_id' => $emp->id,
                'employee_number' => $emp->employee_number,
                'full_name' => $emp->full_name,
                'position_name' => $emp->position?->name,
                'office_name' => $emp->activePlacement?->office?->name,
                'region_name' => $emp->activePlacement?->region?->name,
                'site_name' => $emp->activePlacement?->site?->name ?? 'Kantor Pusat',
                'shift_label' => $roster
                    ? ($roster->is_day_off ? 'Libur' : ($roster->shift?->code.' ('.substr($roster->shift->start_time, 0, 5).'–'.substr($roster->shift->end_time, 0, 5).')'))
                    : 'Tanpa Jadwal',
                'daily_status' => $dailyStatus,
                'needs_review' => $needsReview,
                'clock_in' => $clockIn ? $this->formatRecordForViewer($clockIn) : null,
                'clock_out' => $clockOut ? $this->formatRecordForViewer($clockOut) : null,
            ];
        }

        // Antrean tinjauan (di luar radius / fake GPS) dalam cakupan user
        $pendingReviews = AttendanceRecord::query()
            ->with(['employee:id,employee_number,full_name', 'site:id,code,name'])
            ->where('review_status', 'menunggu_tinjauan')
            ->whereIn('employee_id', empty($empIds) ? [0] : $empIds)
            ->orderByDesc('client_recorded_at')
            ->limit(25)
            ->get()
            ->map(fn (AttendanceRecord $r) => [
                ...$this->formatRecordForViewer($r),
                'employee_number' => $r->employee?->employee_number,
                'employee_name' => $r->employee?->full_name,
                'site_name' => $r->site?->name ?? 'Kantor Pusat',
            ]);

        $regionsQuery = Region::orderBy('name');
        $sitesQuery = Site::orderBy('name');
        if ($user->role->isScopedSupervisor()) {
            $vSites = $user->effectiveVisibleSiteIds();
            $sitesQuery->whereIn('id', empty($vSites) ? [0] : $vSites);
            $rIds = array_values(array_unique(array_merge(
                $user->managedRegionIds(),
                empty($vSites) ? [] : Site::whereIn('id', $vSites)->pluck('region_id')->all(),
            )));
            $regionsQuery->whereIn('id', empty($rIds) ? [0] : $rIds);
        }

        return Inertia::render('Attendance/Monitoring', [
            'date' => $date,
            'counters' => $counters,
            'rows' => $rows,
            'pendingReviews' => $pendingReviews,
            'canReview' => $user->hasRole(UserRole::SUPER_ADMIN, UserRole::HR, UserRole::CONTROL_ROOM, UserRole::COMMAND_CENTER),
            'filters' => [
                'date' => $date,
                'office_id' => $officeId,
                'region_id' => $regionId,
                'site_id' => $siteId,
                'review_only' => $reviewOnly,
            ],
            'options' => [
                'offices' => Office::orderBy('name')->get(['id', 'name']),
                'regions' => $regionsQuery->get(['id', 'office_id', 'name']),
                'sites' => $sitesQuery->get(['id', 'region_id', 'name']),
            ],
        ]);
    }

    /**
     * Tinjauan absensi di luar radius atau indikasi fake GPS.
     */
    public function review(Request $request, AttendanceRecord $record): RedirectResponse
    {
        Gate::authorize('reviewRecord', $record);

        $validated = $request->validate([
            'decision' => ['required', 'in:diterima,ditolak'],
            'review_notes' => ['nullable', 'string', 'max:500'],
        ]);

        $user = $request->user();

        DB::transaction(function () use ($record, $validated, $user) {
            $old = ['review_status' => $record->review_status];

            $record->update([
                'review_status' => $validated['decision'],
                'reviewed_by' => $user->id,
                'reviewed_at' => now(),
                'review_notes' => $validated['review_notes'] ?? null,
            ]);

            $this->attendanceService->recalculateDailySummary($record->employee_id, $record->work_date->format('Y-m-d'));

            AuditLogger::log(
                action: 'attendance_reviewed',
                auditable: $record,
                oldValues: $old,
                newValues: ['review_status' => $validated['decision'], 'review_notes' => $validated['review_notes'] ?? null],
                description: "Meninjau absensi #{$record->id}: {$validated['decision']}",
                actor: $user,
            );
        });

        return back()->with('success', "Status tinjauan absensi berhasil diperbarui menjadi {$validated['decision']}.");
    }

    /**
     * Rekap absensi per periode per karyawan & per site (kontrak input Payroll Tahap 4).
     */
    public function recap(Request $request): Response
    {
        $user = $request->user();
        abort_unless(! $user->role->isFieldEmployee(), 403);

        $startDate = $request->string('start_date')->toString() ?: now(AttendanceService::TIMEZONE)->startOfMonth()->toDateString();
        $endDate = $request->string('end_date')->toString() ?: now(AttendanceService::TIMEZONE)->toDateString();
        $siteId = $request->integer('site_id') ?: null;

        [$employeeRows, $siteRows] = $this->buildRecapData($user, $startDate, $endDate, $siteId);

        $sitesQuery = Site::orderBy('name');
        if ($user->role->isScopedSupervisor()) {
            $ids = $user->effectiveVisibleSiteIds();
            $sitesQuery->whereIn('id', empty($ids) ? [0] : $ids);
        }

        return Inertia::render('Attendance/Recap', [
            'startDate' => $startDate,
            'endDate' => $endDate,
            'siteId' => $siteId,
            'employeeRows' => $employeeRows,
            'siteRows' => $siteRows,
            'sites' => $sitesQuery->get(['id', 'code', 'name']),
        ]);
    }

    public function exportExcel(Request $request): StreamedResponse
    {
        $user = $request->user();
        abort_unless(! $user->role->isFieldEmployee(), 403);

        $startDate = $request->string('start_date')->toString() ?: now(AttendanceService::TIMEZONE)->startOfMonth()->toDateString();
        $endDate = $request->string('end_date')->toString() ?: now(AttendanceService::TIMEZONE)->toDateString();
        $siteId = $request->integer('site_id') ?: null;

        [$employeeRows, $siteRows] = $this->buildRecapData($user, $startDate, $endDate, $siteId);

        return $this->exportService->downloadExcel($startDate, $endDate, $employeeRows, $siteRows);
    }

    private function buildRecapData($user, string $startDate, string $endDate, ?int $siteId): array
    {
        $employees = Employee::query()
            ->visibleTo($user)
            ->with(['activePlacement.office:id,name', 'activePlacement.region:id,name', 'activePlacement.site:id,code,name'])
            ->when($siteId, fn ($q) => $q->whereHas('activePlacement', fn ($pq) => $pq->where('site_id', $siteId)))
            ->orderBy('full_name')
            ->get();

        $empIds = $employees->pluck('id')->all();

        $summariesByEmp = AttendanceDailySummary::whereIn('employee_id', empty($empIds) ? [0] : $empIds)
            ->whereBetween('work_date', [$startDate, $endDate])
            ->get()
            ->groupBy('employee_id');

        $rostersByEmp = Roster::whereIn('employee_id', empty($empIds) ? [0] : $empIds)
            ->whereBetween('work_date', [$startDate, $endDate])
            ->where('is_day_off', false)
            ->get()
            ->groupBy('employee_id');

        $overtimeByEmp = \App\Models\OvertimeRequest::whereIn('employee_id', empty($empIds) ? [0] : $empIds)
            ->whereBetween('work_date', [$startDate, $endDate])
            ->where('status', 'disetujui')
            ->get()
            ->groupBy('employee_id');

        $employeeRows = [];
        $siteBuckets = [];

        foreach ($employees as $emp) {
            $sums = $summariesByEmp->get($emp->id) ?? collect();
            $ots = $overtimeByEmp->get($emp->id) ?? collect();
            $scheduled = ($rostersByEmp->get($emp->id) ?? collect())->count();

            $otWeekday = (int) $ots->where('category', 'hari_kerja')->sum('approved_minutes');
            $otWeekend = (int) $ots->where('category', 'hari_libur_mingguan')->sum('approved_minutes');
            $otHoliday = (int) $ots->where('category', 'hari_libur_nasional')->sum('approved_minutes');

            $hadir = $sums->where('status', 'hadir')->count();
            $terlambat = $sums->where('status', 'terlambat')->count();
            $alpha = $sums->where('status', 'alpha')->count();
            $libur = $sums->where('status', 'libur')->count();
            $cuti = $sums->where('status', 'cuti')->count();
            $izin = $sums->where('status', 'izin')->count();
            $sakit = $sums->where('status', 'sakit')->count();
            $tanpaJadwal = $sums->where('status', 'tanpa_jadwal')->count();
            $totalLate = (int) $sums->sum('late_minutes');
            $totalWorked = (int) $sums->sum('worked_minutes');
            $corrected = $sums->where('is_corrected', true)->count();
            $needsReview = $sums->where('needs_review', true)->count();

            $placement = $emp->activePlacement;
            $siteKey = $placement
                ? (string) ($placement->site_id ?? 'hq-'.$placement->office_id)
                : 'unplaced';

            $row = [
                'employee_id' => $emp->id,
                'employee_number' => $emp->employee_number,
                'full_name' => $emp->full_name,
                'office_name' => $placement?->office?->name,
                'region_name' => $placement?->region?->name,
                'site_code' => $placement?->site?->code,
                'site_name' => $placement ? ($placement->site?->name ?? 'Kantor Pusat ('.$placement->office?->name.')') : 'Belum Ditempatkan',
                'scheduled_days' => $scheduled,
                'hadir' => $hadir,
                'terlambat' => $terlambat,
                'total_late_minutes' => $totalLate,
                'alpha' => $alpha,
                'libur' => $libur,
                'cuti' => $cuti,
                'izin' => $izin,
                'sakit' => $sakit,
                'tanpa_jadwal' => $tanpaJadwal,
                'total_worked_minutes' => $totalWorked,
                'corrected_days' => $corrected,
                'needs_review_days' => $needsReview,
                'ot_weekday_minutes' => $otWeekday,
                'ot_weekend_minutes' => $otWeekend,
                'ot_holiday_minutes' => $otHoliday,
                'total_ot_minutes' => $otWeekday + $otWeekend + $otHoliday,
            ];
            $employeeRows[] = $row;

            if (! isset($siteBuckets[$siteKey])) {
                $siteBuckets[$siteKey] = [
                    'site_code' => $placement ? ($placement->site?->code ?? 'KTR') : '-',
                    'site_name' => $placement ? ($placement->site?->name ?? 'Kantor Pusat ('.$placement->office?->name.')') : 'Belum Ditempatkan',
                    'region_name' => $placement?->region?->name ?? '—',
                    'office_name' => $placement?->office?->name ?? '—',
                    'employee_count' => 0,
                    'hadir' => 0,
                    'terlambat' => 0,
                    'alpha' => 0,
                    'libur' => 0,
                    'leave_count' => 0,
                    'total_worked_minutes' => 0,
                    'total_ot_minutes' => 0,
                    'needs_review_days' => 0,
                ];
            }

            $siteBuckets[$siteKey]['employee_count']++;
            $siteBuckets[$siteKey]['hadir'] += $hadir;
            $siteBuckets[$siteKey]['terlambat'] += $terlambat;
            $siteBuckets[$siteKey]['alpha'] += $alpha;
            $siteBuckets[$siteKey]['libur'] += $libur;
            $siteBuckets[$siteKey]['leave_count'] += ($cuti + $izin + $sakit);
            $siteBuckets[$siteKey]['total_worked_minutes'] += $totalWorked;
            $siteBuckets[$siteKey]['total_ot_minutes'] += ($otWeekday + $otWeekend + $otHoliday);
            $siteBuckets[$siteKey]['needs_review_days'] += $needsReview;
        }

        return [$employeeRows, array_values($siteBuckets)];
    }

    private function formatRecordForViewer(AttendanceRecord $record): array
    {
        return [
            'id' => $record->id,
            'work_date' => $record->work_date?->format('Y-m-d'),
            'type' => $record->type,
            'client_recorded_at' => $record->client_recorded_at?->timezone(AttendanceService::TIMEZONE)->format('d/m/Y H:i:s'),
            'server_received_at' => $record->server_received_at?->timezone(AttendanceService::TIMEZONE)->format('d/m/Y H:i:s'),
            'recorded_offline' => $record->recorded_offline,
            'latitude' => (float) $record->latitude,
            'longitude' => (float) $record->longitude,
            'accuracy_meters' => $record->accuracy_meters !== null ? (float) $record->accuracy_meters : null,
            'distance_meters' => $record->distance_meters,
            'geofence_radius_meters' => $record->geofence_radius_meters,
            'is_within_radius' => $record->is_within_radius,
            'status' => $record->status,
            'late_minutes' => $record->late_minutes,
            'fake_gps_suspected' => $record->fake_gps_suspected,
            'fake_gps_reasons' => $record->fake_gps_reasons ?? [],
            'review_status' => $record->review_status,
            'review_notes' => $record->review_notes,
            'selfie_url' => route('attendance.selfie', $record->id),
        ];
    }
}
