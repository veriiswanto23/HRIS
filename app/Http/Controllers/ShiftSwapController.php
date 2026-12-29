<?php

namespace App\Http\Controllers;

use App\Enums\UserRole;
use App\Models\AppNotification;
use App\Models\Employee;
use App\Models\Roster;
use App\Models\ShiftSwap;
use App\Models\User;
use App\Services\AttendanceService;
use App\Services\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class ShiftSwapController extends Controller
{
    public function __construct(
        private readonly AttendanceService $attendanceService,
    ) {}

    public function index(Request $request): Response
    {
        $user = $request->user();

        $query = ShiftSwap::query()->with([
            'requester:id,employee_number,full_name',
            'target:id,employee_number,full_name',
            'requesterRoster.shift:id,code,name,start_time,end_time',
            'targetRoster.shift:id,code,name,start_time,end_time',
            'reviewer:id,name',
        ]);

        if ($user->role->isFieldEmployee()) {
            $empId = $user->employee_id ?? 0;
            $query->where(fn ($q) => $q->where('requester_employee_id', $empId)->orWhere('target_employee_id', $empId));
        } elseif ($user->role->isScopedSupervisor()) {
            $visibleIds = Employee::visibleTo($user)->pluck('id')->all();
            $query->whereIn('requester_employee_id', empty($visibleIds) ? [0] : $visibleIds);
        }

        $swaps = $query->orderByDesc('created_at')->paginate(15)->withQueryString();

        // Data dropdown pengajuan (untuk karyawan/user yang terhubung ke employee)
        $myUpcomingRosters = [];
        $colleagueRosters = [];

        if ($user->employee_id) {
            $myEmployee = Employee::with('activePlacement')->find($user->employee_id);
            $myUpcomingRosters = Roster::with('shift:id,code,name,start_time,end_time')
                ->where('employee_id', $user->employee_id)
                ->where('work_date', '>=', now('Asia/Jakarta')->toDateString())
                ->where('is_day_off', false)
                ->orderBy('work_date')
                ->get();

            $siteId = $myEmployee?->activePlacement?->site_id;
            $colleagueRosters = Roster::with(['employee:id,employee_number,full_name', 'shift:id,code,name,start_time,end_time'])
                ->where('employee_id', '!=', $user->employee_id)
                ->where('work_date', '>=', now('Asia/Jakarta')->toDateString())
                ->when($siteId, fn ($q) => $q->where('site_id', $siteId))
                ->orderBy('work_date')
                ->limit(80)
                ->get();
        }

        return Inertia::render('Attendance/ShiftSwaps', [
            'swaps' => $swaps,
            'myUpcomingRosters' => $myUpcomingRosters,
            'colleagueRosters' => $colleagueRosters,
            'canApprove' => $user->hasRole(UserRole::SUPER_ADMIN, UserRole::HR, UserRole::CONTROL_ROOM, UserRole::COMMAND_CENTER),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user->employee_id !== null, 403, 'Akun Anda belum terhubung dengan data karyawan.');

        $validated = $request->validate([
            'requester_roster_id' => ['required', 'exists:rosters,id'],
            'target_roster_id' => ['required', 'exists:rosters,id'],
            'reason' => ['required', 'string', 'max:500'],
        ]);

        $reqRoster = Roster::findOrFail($validated['requester_roster_id']);
        $tgtRoster = Roster::findOrFail($validated['target_roster_id']);

        if ((int) $reqRoster->employee_id !== (int) $user->employee_id) {
            abort(403, 'Anda hanya dapat mengajukan tukar shift milik Anda sendiri.');
        }

        if ((int) $tgtRoster->employee_id === (int) $user->employee_id) {
            throw ValidationException::withMessages([
                'target_roster_id' => 'Pilih jadwal rekan kerja lain untuk ditukar.',
            ]);
        }

        $swap = ShiftSwap::create([
            'requester_employee_id' => $reqRoster->employee_id,
            'target_employee_id' => $tgtRoster->employee_id,
            'requester_roster_id' => $reqRoster->id,
            'target_roster_id' => $tgtRoster->id,
            'reason' => $validated['reason'],
            'status' => 'menunggu',
        ]);

        AuditLogger::log('shift_swap_requested', $swap, null, $swap->toArray(), 'Mengajukan tukar shift', actor: $user);

        return back()->with('success', 'Pengajuan tukar shift berhasil dikirim dan menunggu persetujuan supervisor.');
    }

    public function review(Request $request, ShiftSwap $shiftSwap): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user->hasRole(UserRole::SUPER_ADMIN, UserRole::HR, UserRole::CONTROL_ROOM, UserRole::COMMAND_CENTER), 403);

        if ($user->role->isScopedSupervisor()) {
            $canSeeRequester = Employee::visibleTo($user)->whereKey($shiftSwap->requester_employee_id)->exists();
            abort_unless($canSeeRequester, 403, 'Pengajuan tukar shift ini di luar wilayah/site Anda.');

            if ($user->employee_id && (int) $user->employee_id === (int) $shiftSwap->requester_employee_id) {
                abort(403, 'Anda tidak dapat menyetujui pengajuan tukar shift Anda sendiri.');
            }
        }

        if ($shiftSwap->status !== 'menunggu') {
            return back()->with('error', 'Pengajuan tukar shift ini sudah diproses.');
        }

        $validated = $request->validate([
            'decision' => ['required', 'in:disetujui,ditolak'],
            'review_notes' => ['nullable', 'string', 'max:500'],
        ]);

        DB::transaction(function () use ($shiftSwap, $validated, $user) {
            if ($validated['decision'] === 'disetujui') {
                $r1 = Roster::whereKey($shiftSwap->requester_roster_id)->lockForUpdate()->firstOrFail();
                $r2 = Roster::whereKey($shiftSwap->target_roster_id)->lockForUpdate()->firstOrFail();

                $old1 = ['shift_id' => $r1->shift_id, 'is_day_off' => $r1->is_day_off];
                $old2 = ['shift_id' => $r2->shift_id, 'is_day_off' => $r2->is_day_off];

                $r1->update(['shift_id' => $old2['shift_id'], 'is_day_off' => $old2['is_day_off'], 'notes' => "Tukar shift #{$shiftSwap->id} disetujui"]);
                $r2->update(['shift_id' => $old1['shift_id'], 'is_day_off' => $old1['is_day_off'], 'notes' => "Tukar shift #{$shiftSwap->id} disetujui"]);

                $this->attendanceService->recalculateDailySummary($r1->employee_id, $r1->work_date->format('Y-m-d'));
                $this->attendanceService->recalculateDailySummary($r2->employee_id, $r2->work_date->format('Y-m-d'));
            }

            $shiftSwap->update([
                'status' => $validated['decision'],
                'reviewed_by' => $user->id,
                'reviewed_at' => now(),
                'review_notes' => $validated['review_notes'] ?? null,
            ]);

            // Notifikasi in-app ke pemohon & target
            $recipientIds = User::whereIn('employee_id', [$shiftSwap->requester_employee_id, $shiftSwap->target_employee_id])
                ->pluck('id')
                ->all();

            foreach ($recipientIds as $uid) {
                AppNotification::create([
                    'user_id' => $uid,
                    'type' => 'shift_swap_reviewed',
                    'title' => 'Tukar Shift '.($validated['decision'] === 'disetujui' ? 'Disetujui' : 'Ditolak'),
                    'message' => "Pengajuan tukar shift #{$shiftSwap->id} telah {$validated['decision']} oleh {$user->name}.",
                    'data' => ['shift_swap_id' => $shiftSwap->id],
                    'created_at' => now(),
                ]);
            }

            AuditLogger::log(
                action: 'shift_swap_'.$validated['decision'],
                auditable: $shiftSwap,
                oldValues: ['status' => 'menunggu'],
                newValues: ['status' => $validated['decision'], 'review_notes' => $validated['review_notes'] ?? null],
                description: "Keputusan tukar shift #{$shiftSwap->id}: {$validated['decision']}",
                actor: $user,
            );
        });

        return back()->with('success', "Pengajuan tukar shift berhasil {$validated['decision']}.");
    }
}
