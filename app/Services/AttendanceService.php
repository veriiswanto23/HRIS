<?php

namespace App\Services;

use App\Enums\UserRole;
use App\Models\AppNotification;
use App\Models\AttendanceCorrection;
use App\Models\AttendanceDailySummary;
use App\Models\AttendanceRecord;
use App\Models\Employee;
use App\Models\EmployeePlacement;
use App\Models\Roster;
use App\Models\Site;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class AttendanceService
{
    public const TIMEZONE = 'Asia/Jakarta';

    /**
     * Menghitung jarak Haversine dalam meter antara dua titik koordinat GPS.
     */
    public static function haversineDistanceMeters(
        float $lat1,
        float $lon1,
        float $lat2,
        float $lon2,
    ): int {
        $earthRadius = 6371000.0; // meter
        $dLat = deg2rad($lat2 - $lat1);
        $dLon = deg2rad($lon2 - $lon1);

        $a = sin($dLat / 2) * sin($dLat / 2)
            + cos(deg2rad($lat1)) * cos(deg2rad($lat2))
            * sin($dLon / 2) * sin($dLon / 2);

        $c = 2 * atan2(sqrt($a), sqrt(1 - $a));

        return (int) round($earthRadius * $c);
    }

    /**
     * Mencari penempatan AKTIF karyawan PADA tanggal tertentu (bukan penempatan terakhir!).
     */
    public function activePlacementOnDate(int $employeeId, string $date): ?EmployeePlacement
    {
        return EmployeePlacement::query()
            ->with('site')
            ->where('employee_id', $employeeId)
            ->where('start_date', '<=', $date)
            ->where(function ($q) use ($date) {
                $q->whereNull('end_date')->orWhere('end_date', '>=', $date);
            })
            ->orderByDesc('start_date')
            ->orderByDesc('id')
            ->first();
    }

    /**
     * Menentukan work_date untuk absen masuk/pulang (menangani shift malam lintas hari).
     */
    public function resolveWorkDateForEvent(Employee $employee, string $type, Carbon $recordedAt): array
    {
        $localTime = $recordedAt->copy()->timezone(self::TIMEZONE);
        $eventDate = $localTime->toDateString();

        if ($type === 'clock_in') {
            $roster = Roster::with('shift')
                ->where('employee_id', $employee->id)
                ->where('work_date', $eventDate)
                ->first();

            return ['work_date' => $eventDate, 'roster' => $roster];
        }

        // clock_out: prioritaskan shift aktif hari ini jika sudah ada clock_in hari ini
        $todayClockIn = AttendanceRecord::where('employee_id', $employee->id)
            ->where('work_date', $eventDate)
            ->where('type', 'clock_in')
            ->where('status', '!=', 'ditolak')
            ->where('review_status', '!=', 'ditolak')
            ->first();

        if ($todayClockIn) {
            $roster = Roster::with('shift')
                ->where('employee_id', $employee->id)
                ->where('work_date', $eventDate)
                ->first();

            return ['work_date' => $eventDate, 'roster' => $roster, 'clock_in' => $todayClockIn];
        }

        // Cek shift malam kemarin yang sudah ada clock_in namun belum clock_out
        $yesterday = $localTime->copy()->subDay()->toDateString();
        $yesterdayClockIn = AttendanceRecord::where('employee_id', $employee->id)
            ->where('work_date', $yesterday)
            ->where('type', 'clock_in')
            ->where('status', '!=', 'ditolak')
            ->where('review_status', '!=', 'ditolak')
            ->first();

        if ($yesterdayClockIn) {
            $yesterdayRoster = Roster::with('shift')
                ->where('employee_id', $employee->id)
                ->where('work_date', $yesterday)
                ->first();

            $hasYesterdayClockOut = AttendanceRecord::where('employee_id', $employee->id)
                ->where('work_date', $yesterday)
                ->where('type', 'clock_out')
                ->where('status', '!=', 'ditolak')
                ->where('review_status', '!=', 'ditolak')
                ->exists();

            if (! $hasYesterdayClockOut && $yesterdayRoster?->shift?->is_overnight) {
                return ['work_date' => $yesterday, 'roster' => $yesterdayRoster, 'clock_in' => $yesterdayClockIn];
            }
        }

        // Tidak ada clock_in yang cocok
        return ['work_date' => $eventDate, 'roster' => null, 'clock_in' => null];
    }

    /**
     * Deteksi indikasi Fake GPS / lokasi palsu (ditandai untuk ditinjau HR, tidak diam-diam diterima).
     *
     * @return array<int, string>
     */
    public function detectFakeGps(
        Employee $employee,
        float $latitude,
        float $longitude,
        ?float $accuracyMeters,
        bool $isMockReported,
        Carbon $recordedAt,
    ): array {
        $reasons = [];

        if ($isMockReported) {
            $reasons[] = 'Perangkat melaporkan lokasi simulasi (mock location aktif).';
        }

        if ($accuracyMeters !== null && $accuracyMeters <= 0.0) {
            $reasons[] = 'Akurasi GPS bernilai 0 meter (indikasi koordinat buatan).';
        } elseif ($accuracyMeters !== null && $accuracyMeters > 200.0) {
            $reasons[] = sprintf('Akurasi GPS sangat rendah (%.0f meter).', $accuracyMeters);
        }

        // Cek anomali kecepatan perpindahan terhadap absen sebelumnya dalam rentang 2 jam
        $previous = AttendanceRecord::where('employee_id', $employee->id)
            ->where('client_recorded_at', '<', $recordedAt)
            ->where('client_recorded_at', '>=', $recordedAt->copy()->subHours(2))
            ->orderByDesc('client_recorded_at')
            ->first();

        if ($previous) {
            $minutesDiff = max(1, (int) $previous->client_recorded_at->diffInMinutes($recordedAt));
            $distanceMeters = self::haversineDistanceMeters(
                (float) $previous->latitude,
                (float) $previous->longitude,
                $latitude,
                $longitude,
            );
            $speedKmh = ($distanceMeters / 1000) / ($minutesDiff / 60);

            if ($distanceMeters > 5000 && $speedKmh > 250) {
                $reasons[] = sprintf(
                    'Perpindahan lokasi tidak wajar (%.1f km dalam %d menit).',
                    $distanceMeters / 1000,
                    $minutesDiff,
                );
            }
        }

        return $reasons;
    }

    /**
     * Mencatat absensi masuk/pulang (online maupun sinkronisasi offline idempotent).
     *
     * @param  array{
     *   type: string,
     *   client_uuid: string,
     *   client_recorded_at?: string|null,
     *   recorded_offline?: bool,
     *   latitude: float|string,
     *   longitude: float|string,
     *   accuracy_meters?: float|string|null,
     *   is_mock_location?: bool,
     *   device_info?: string|null,
     * }  $payload
     * @return array{record: AttendanceRecord, already_synced: bool}
     *
     * @throws ValidationException
     */
    public function record(
        Employee $employee,
        array $payload,
        UploadedFile $selfie,
        ?User $actor = null,
    ): array {
        $clientUuid = (string) $payload['client_uuid'];

        // Idempotency: bila client_uuid sudah pernah tersinkron, kembalikan record lama tanpa duplikat
        $existing = AttendanceRecord::where('client_uuid', $clientUuid)->first();
        if ($existing) {
            return ['record' => $existing, 'already_synced' => true];
        }

        $type = (string) $payload['type'];
        $serverNow = now(self::TIMEZONE);
        $isOffline = (bool) ($payload['recorded_offline'] ?? false);

        // Untuk absen online gunakan waktu server agar jam tidak bisa dimanipulasi;
        // untuk absen offline pertahankan jam asli perangkat namun tidak boleh di masa depan > 5 menit.
        if ($isOffline && ! empty($payload['client_recorded_at'])) {
            $recordedAt = Carbon::parse($payload['client_recorded_at'])->timezone(self::TIMEZONE);
            if ($recordedAt->gt($serverNow->copy()->addMinutes(5))) {
                $recordedAt = $serverNow->copy();
            }
        } else {
            $recordedAt = $serverNow->copy();
        }

        $resolved = $this->resolveWorkDateForEvent($employee, $type, $recordedAt);
        $workDate = $resolved['work_date'];
        /** @var Roster|null $roster */
        $roster = $resolved['roster'];

        // Absen pulang tanpa absen masuk ditangani eksplisit
        if ($type === 'clock_out' && empty($resolved['clock_in'])) {
            throw ValidationException::withMessages([
                'type' => 'Tidak dapat absen pulang karena belum ada absen masuk yang aktif untuk shift/tanggal ini.',
            ]);
        }

        // Cek absen ganda untuk tanggal kerja & tipe yang sama
        $duplicate = AttendanceRecord::where('employee_id', $employee->id)
            ->where('work_date', $workDate)
            ->where('type', $type)
            ->where('status', '!=', 'ditolak')
            ->where('review_status', '!=', 'ditolak')
            ->exists();

        if ($duplicate) {
            $label = $type === 'clock_in' ? 'Absen masuk' : 'Absen pulang';
            throw ValidationException::withMessages([
                'type' => "{$label} untuk tanggal kerja {$workDate} sudah tercatat.",
            ]);
        }

        $lat = (float) $payload['latitude'];
        $lon = (float) $payload['longitude'];
        $accuracy = isset($payload['accuracy_meters']) && $payload['accuracy_meters'] !== ''
            ? (float) $payload['accuracy_meters']
            : null;
        $isMockReported = (bool) ($payload['is_mock_location'] ?? false);

        // Ambil penempatan aktif PADA TANGGAL ABSEN (bukan penempatan terakhir!)
        $placement = $this->activePlacementOnDate($employee->id, $workDate);
        $site = $roster?->site_id ? Site::find($roster->site_id) : $placement?->site;

        $distanceMeters = null;
        $radiusMeters = null;
        $isWithinRadius = false;

        if ($site) {
            $distanceMeters = self::haversineDistanceMeters(
                $lat,
                $lon,
                (float) $site->latitude,
                (float) $site->longitude,
            );
            $radiusMeters = (int) $site->attendance_radius_meters;
            $isWithinRadius = $distanceMeters <= $radiusMeters;
        } else {
            // Bila staf kantor pusat tanpa site GPS, tandai perlu tinjauan agar tidak diam-diam dianggap valid lapangan
            $isWithinRadius = false;
        }

        $fakeGpsReasons = $this->detectFakeGps($employee, $lat, $lon, $accuracy, $isMockReported, $recordedAt);
        $fakeGpsSuspected = ! empty($fakeGpsReasons);

        // Hitung keterlambatan terhadap shift & toleransi
        $lateMinutes = 0;
        if ($type === 'clock_in' && $roster && ! $roster->is_day_off && $roster->shift) {
            $shiftStart = Carbon::parse($workDate.' '.$roster->shift->start_time, self::TIMEZONE);
            $tolerance = (int) $roster->shift->late_tolerance_minutes;
            $deadline = $shiftStart->copy()->addMinutes($tolerance);

            if ($recordedAt->gt($deadline)) {
                $lateMinutes = (int) $shiftStart->diffInMinutes($recordedAt);
            }
        }

        // Aturan A1 yang disetujui: di luar radius tetap disimpan tetapi ditandai & wajib ditinjau
        $status = 'tepat_waktu';
        $reviewStatus = 'tidak_perlu';

        if (! $isWithinRadius) {
            $status = 'di_luar_radius';
            $reviewStatus = 'menunggu_tinjauan';
        } elseif ($lateMinutes > 0) {
            $status = 'terlambat';
        }

        if ($fakeGpsSuspected) {
            $reviewStatus = 'menunggu_tinjauan';
        }

        // Simpan foto selfie di disk PRIVAT (storage/app/private)
        $ext = strtolower($selfie->getClientOriginalExtension() ?: 'jpg');
        if (! in_array($ext, ['jpg', 'jpeg', 'png', 'webp'], true)) {
            $ext = 'jpg';
        }
        $selfiePath = sprintf('attendance-selfies/%s/%s.%s', $recordedAt->format('Y-m'), $clientUuid, $ext);
        Storage::disk('local')->put($selfiePath, file_get_contents($selfie->getRealPath()));

        $record = DB::transaction(function () use (
            $employee,
            $placement,
            $site,
            $roster,
            $workDate,
            $type,
            $clientUuid,
            $recordedAt,
            $serverNow,
            $isOffline,
            $lat,
            $lon,
            $accuracy,
            $distanceMeters,
            $radiusMeters,
            $isWithinRadius,
            $status,
            $lateMinutes,
            $fakeGpsSuspected,
            $fakeGpsReasons,
            $reviewStatus,
            $selfiePath,
            $selfie,
            $payload,
            $actor,
        ) {
            $record = AttendanceRecord::create([
                'employee_id' => $employee->id,
                'placement_id' => $placement?->id,
                'site_id' => $site?->id,
                'roster_id' => $roster?->id,
                'work_date' => $workDate,
                'type' => $type,
                'client_uuid' => $clientUuid,
                'client_recorded_at' => $recordedAt,
                'server_received_at' => $serverNow,
                'recorded_offline' => $isOffline,
                'latitude' => $lat,
                'longitude' => $lon,
                'accuracy_meters' => $accuracy,
                'distance_meters' => $distanceMeters,
                'geofence_radius_meters' => $radiusMeters,
                'is_within_radius' => $isWithinRadius,
                'status' => $status,
                'late_minutes' => $lateMinutes,
                'fake_gps_suspected' => $fakeGpsSuspected,
                'fake_gps_reasons' => $fakeGpsSuspected ? $fakeGpsReasons : null,
                'review_status' => $reviewStatus,
                'selfie_path' => $selfiePath,
                'selfie_mime' => $selfie->getMimeType() ?: 'image/jpeg',
                'device_info' => isset($payload['device_info']) ? Str::limit((string) $payload['device_info'], 250) : null,
            ]);

            $this->recalculateDailySummary($employee->id, $workDate);

            AuditLogger::log(
                action: $isOffline ? 'attendance_synced_offline' : 'attendance_recorded',
                auditable: $record,
                newValues: [
                    'employee_id' => $employee->id,
                    'work_date' => $workDate,
                    'type' => $type,
                    'status' => $status,
                    'distance_meters' => $distanceMeters,
                    'is_within_radius' => $isWithinRadius,
                    'late_minutes' => $lateMinutes,
                    'fake_gps_suspected' => $fakeGpsSuspected,
                    'review_status' => $reviewStatus,
                    'recorded_offline' => $isOffline,
                ],
                description: sprintf(
                    '%s %s (%s) — %s%s',
                    $type === 'clock_in' ? 'Absen masuk' : 'Absen pulang',
                    $employee->full_name,
                    $workDate,
                    $status,
                    $isOffline ? ' [offline sync]' : '',
                ),
                actor: $actor,
            );

            if ($reviewStatus === 'menunggu_tinjauan') {
                $this->notifyReviewersForAttendance($record, $employee, $site);
            }

            return $record;
        });

        return ['record' => $record, 'already_synced' => false];
    }

    /**
     * Menghitung ulang status harian per karyawan pada tanggal tertentu.
     * Karyawan tanpa jadwal TIDAK dianggap alpha (berstatus tanpa_jadwal).
     */
    public function recalculateDailySummary(int $employeeId, string $workDate): AttendanceDailySummary
    {
        $roster = Roster::with('shift')
            ->where('employee_id', $employeeId)
            ->where('work_date', $workDate)
            ->first();

        $placement = $this->activePlacementOnDate($employeeId, $workDate);
        $siteId = $roster?->site_id ?? $placement?->site_id;

        $records = AttendanceRecord::where('employee_id', $employeeId)
            ->where('work_date', $workDate)
            ->where('status', '!=', 'ditolak')
            ->where('review_status', '!=', 'ditolak')
            ->orderBy('client_recorded_at')
            ->get();

        $clockIn = $records->firstWhere('type', 'clock_in');
        $clockOut = $records->firstWhere('type', 'clock_out');

        $approvedCorrections = AttendanceCorrection::where('employee_id', $employeeId)
            ->where('work_date', $workDate)
            ->where('status', 'disetujui')
            ->orderBy('reviewed_at')
            ->get();

        $clockInAt = $clockIn?->client_recorded_at;
        $clockOutAt = $clockOut?->client_recorded_at;
        $isCorrected = $approvedCorrections->isNotEmpty();
        $overrideStatus = null;

        foreach ($approvedCorrections as $corr) {
            if ($corr->type === 'clock_in' && $corr->requested_time) {
                $clockInAt = $corr->requested_time;
            } elseif ($corr->type === 'clock_out' && $corr->requested_time) {
                $clockOutAt = $corr->requested_time;
            } elseif ($corr->type === 'ubah_status' && $corr->requested_status) {
                $overrideStatus = $corr->requested_status;
            }
        }

        // Hitung ulang keterlambatan bila ada koreksi clock_in
        $lateMinutes = $clockIn?->late_minutes ?? 0;
        if ($isCorrected && $clockInAt && $roster && ! $roster->is_day_off && $roster->shift) {
            $shiftStart = Carbon::parse($workDate.' '.$roster->shift->start_time, self::TIMEZONE);
            $deadline = $shiftStart->copy()->addMinutes((int) $roster->shift->late_tolerance_minutes);
            $localIn = $clockInAt->copy()->timezone(self::TIMEZONE);
            $lateMinutes = $localIn->gt($deadline) ? (int) $shiftStart->diffInMinutes($localIn) : 0;
        }

        $workedMinutes = 0;
        if ($clockInAt && $clockOutAt && $clockOutAt->gt($clockInAt)) {
            $workedMinutes = (int) $clockInAt->diffInMinutes($clockOutAt);
        }

        $needsReview = $records->contains(fn ($r) => $r->review_status === 'menunggu_tinjauan');

        $today = now(self::TIMEZONE)->toDateString();

        $approvedLeave = \App\Models\LeaveRequest::with('leaveType')
            ->where('employee_id', $employeeId)
            ->where('status', 'disetujui')
            ->where('start_date', '<=', $workDate)
            ->where('end_date', '>=', $workDate)
            ->first();

        if ($overrideStatus && in_array($overrideStatus, ['hadir', 'terlambat', 'alpha', 'libur', 'cuti', 'izin', 'sakit', 'tanpa_jadwal'], true)) {
            $status = $overrideStatus;
        } elseif ($approvedLeave) {
            $status = $approvedLeave->leaveType?->attendance_status ?? 'cuti';
        } elseif ($clockInAt) {
            $status = $lateMinutes > 0 ? 'terlambat' : 'hadir';
        } elseif ($roster && $roster->is_day_off) {
            $status = 'libur';
        } elseif ($roster && ! $roster->is_day_off) {
            $status = 'alpha';
        } else {
            // Karyawan TANPA JADWAL tidak dianggap alpha!
            $status = 'tanpa_jadwal';
        }

        return AttendanceDailySummary::updateOrCreate(
            ['employee_id' => $employeeId, 'work_date' => $workDate],
            [
                'site_id' => $siteId,
                'roster_id' => $roster?->id,
                'clock_in_at' => $clockInAt,
                'clock_out_at' => $clockOutAt,
                'status' => $status,
                'late_minutes' => $lateMinutes,
                'worked_minutes' => $workedMinutes,
                'is_corrected' => $isCorrected,
                'needs_review' => $needsReview,
            ],
        );
    }

    /**
     * Mengirim notifikasi in-app ke Supervisor penanggung jawab site & HR saat absen butuh tinjauan.
     */
    private function notifyReviewersForAttendance(AttendanceRecord $record, Employee $employee, ?Site $site): void
    {
        $recipientIds = User::where('role', UserRole::HR->value)
            ->where('is_active', true)
            ->pluck('id')
            ->all();

        if ($site && $site->supervisor_user_id) {
            $recipientIds[] = $site->supervisor_user_id;
        }

        $reason = $record->fake_gps_suspected
            ? 'terindikasi lokasi palsu (fake GPS)'
            : 'di luar radius geofence site';

        foreach (array_unique($recipientIds) as $userId) {
            AppNotification::create([
                'user_id' => $userId,
                'type' => 'attendance_review_required',
                'title' => 'Absensi Perlu Tinjauan',
                'message' => "{$employee->full_name} ({$record->work_date->format('d/m/Y')}) melakukan absen {$reason}.",
                'data' => [
                    'attendance_record_id' => $record->id,
                    'employee_id' => $employee->id,
                    'work_date' => $record->work_date->format('Y-m-d'),
                ],
                'created_at' => now(),
            ]);
        }
    }
}
