<?php

namespace App\Console\Commands;

use App\Models\AppNotification;
use App\Models\AttendanceRecord;
use App\Models\Roster;
use App\Models\User;
use App\Services\AttendanceService;
use Carbon\Carbon;
use Illuminate\Console\Command;

class SendAttendanceReminders extends Command
{
    protected $signature = 'attendance:send-reminders';

    protected $description = 'Mengirim notifikasi in-app pengingat absen ke karyawan dan supervisor jika belum absen melewati toleransi.';

    public function handle(): int
    {
        $now = now(AttendanceService::TIMEZONE);
        $today = $now->toDateString();

        $rosters = Roster::with(['employee', 'shift', 'site'])
            ->where('work_date', $today)
            ->where('is_day_off', false)
            ->whereNotNull('shift_id')
            ->get();

        $sent = 0;

        foreach ($rosters as $roster) {
            if (! $roster->shift) {
                continue;
            }

            $deadline = Carbon::parse($today.' '.$roster->shift->start_time, AttendanceService::TIMEZONE)
                ->addMinutes((int) $roster->shift->late_tolerance_minutes);

            if ($now->lte($deadline)) {
                continue;
            }

            $hasClockIn = AttendanceRecord::where('employee_id', $roster->employee_id)
                ->where('work_date', $today)
                ->where('type', 'clock_in')
                ->where('review_status', '!=', 'ditolak')
                ->exists();

            if ($hasClockIn) {
                continue;
            }

            // Cegah duplikasi pengingat hari yang sama
            $empUserId = User::where('employee_id', $roster->employee_id)->value('id');
            if ($empUserId) {
                $already = AppNotification::where('user_id', $empUserId)
                    ->where('type', 'late_clock_in_reminder')
                    ->whereDate('created_at', $today)
                    ->exists();

                if (! $already) {
                    AppNotification::create([
                        'user_id' => $empUserId,
                        'type' => 'late_clock_in_reminder',
                        'title' => 'Pengingat Absen Masuk',
                        'message' => "Jadwal shift {$roster->shift->name} ({$roster->shift->start_time}) sudah melewati batas toleransi. Segera lakukan absen masuk.",
                        'data' => ['work_date' => $today, 'roster_id' => $roster->id],
                        'created_at' => now(),
                    ]);
                    $sent++;
                }
            }

            if ($roster->site?->supervisor_user_id) {
                $spvAlready = AppNotification::where('user_id', $roster->site->supervisor_user_id)
                    ->where('type', 'supervisor_absent_alert')
                    ->whereDate('created_at', $today)
                    ->whereJsonContains('data->employee_id', $roster->employee_id)
                    ->exists();

                if (! $spvAlready) {
                    AppNotification::create([
                        'user_id' => $roster->site->supervisor_user_id,
                        'type' => 'supervisor_absent_alert',
                        'title' => 'Karyawan Belum Absen Masuk',
                        'message' => "{$roster->employee->full_name} di {$roster->site->name} belum absen masuk melewati batas toleransi shift {$roster->shift->name}.",
                        'data' => ['work_date' => $today, 'employee_id' => $roster->employee_id],
                        'created_at' => now(),
                    ]);
                    $sent++;
                }
            }
        }

        $this->info("Pengingat in-app terkirim: {$sent}");

        return self::SUCCESS;
    }
}
