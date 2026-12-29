<?php

namespace App\Console\Commands;

use App\Models\AppNotification;
use App\Models\LeaveBalance;
use App\Models\User;
use Illuminate\Console\Command;

class SendLeaveExpiryReminders extends Command
{
    protected $signature = 'leave:send-expiry-reminders';

    protected $description = 'Mengirim pengingat in-app untuk saldo cuti carry-over yang akan hangus dalam 30 hari.';

    public function handle(): int
    {
        $today = now('Asia/Jakarta')->toDateString();
        $in30Days = now('Asia/Jakarta')->addDays(30)->toDateString();

        $balances = LeaveBalance::with(['employee', 'leaveType'])
            ->where('carry_over_days', '>', 0)
            ->whereNotNull('carried_expires_at')
            ->whereBetween('carried_expires_at', [$today, $in30Days])
            ->get();

        $sent = 0;

        foreach ($balances as $bal) {
            $remaining = $bal->availableDays($today);
            if ($remaining <= 0) {
                continue;
            }

            $userId = User::where('employee_id', $bal->employee_id)->value('id');
            if (! $userId) {
                continue;
            }

            $already = AppNotification::where('user_id', $userId)
                ->where('type', 'leave_expiry_reminder')
                ->whereJsonContains('data->leave_balance_id', $bal->id)
                ->exists();

            if (! $already) {
                AppNotification::create([
                    'user_id' => $userId,
                    'type' => 'leave_expiry_reminder',
                    'title' => 'Pengingat Saldo Cuti Akan Hangus',
                    'message' => "Saldo carry-over {$bal->leaveType->name} Anda ({$bal->carry_over_days} hari) akan hangus pada {$bal->carried_expires_at->format('d/m/Y')}.",
                    'data' => ['leave_balance_id' => $bal->id],
                    'created_at' => now(),
                ]);
                $sent++;
            }
        }

        $this->info("Pengingat saldo cuti hangus terkirim: {$sent}");

        return self::SUCCESS;
    }
}
