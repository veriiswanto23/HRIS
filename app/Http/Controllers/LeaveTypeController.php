<?php

namespace App\Http\Controllers;

use App\Models\LeaveType;
use App\Services\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class LeaveTypeController extends Controller
{
    public function index(Request $request): Response
    {
        abort_unless(! $request->user()->role->isFieldEmployee(), 403);

        return Inertia::render('Leave/Types', [
            'leaveTypes' => LeaveType::orderBy('name')->get(),
            'canManage' => $request->user()->role->canManageOrganization(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        abort_unless($request->user()->role->canManageOrganization(), 403);

        $validated = $request->validate([
            'code' => ['required', 'string', 'max:30', Rule::unique('leave_types', 'code')->whereNull('deleted_at')],
            'name' => ['required', 'string', 'max:120'],
            'attendance_status' => ['required', 'in:cuti,izin,sakit'],
            'annual_quota' => ['required', 'integer', 'min:0', 'max:365'],
            'min_tenure_months' => ['required', 'integer', 'min:0', 'max:60'],
            'deducts_balance' => ['boolean'],
            'allow_negative_balance' => ['boolean'],
            'requires_attachment' => ['boolean'],
            'attachment_required_after_days' => ['required', 'integer', 'min:0', 'max:30'],
            'min_notice_days' => ['required', 'integer', 'min:0', 'max:90'],
            'allow_retroactive' => ['boolean'],
            'max_retroactive_days' => ['required', 'integer', 'min:0', 'max:30'],
            'max_carry_over_days' => ['nullable', 'integer', 'min:0', 'max:365'],
            'carry_over_expiry_month' => ['nullable', 'integer', 'between:1,12'],
            'requires_hr_approval' => ['boolean'],
            'is_paid' => ['boolean'],
            'is_active' => ['boolean'],
        ]);

        $type = LeaveType::create([
            ...$validated,
            'code' => strtoupper(trim($validated['code'])),
        ]);

        AuditLogger::log('created', $type, null, $type->toArray(), "Menambahkan jenis cuti/izin {$type->name}");

        return back()->with('success', "Jenis {$type->name} berhasil ditambahkan.");
    }

    public function update(Request $request, LeaveType $leaveType): RedirectResponse
    {
        abort_unless($request->user()->role->canManageOrganization(), 403);

        $validated = $request->validate([
            'code' => ['required', 'string', 'max:30', Rule::unique('leave_types', 'code')->ignore($leaveType->id)->whereNull('deleted_at')],
            'name' => ['required', 'string', 'max:120'],
            'attendance_status' => ['required', 'in:cuti,izin,sakit'],
            'annual_quota' => ['required', 'integer', 'min:0', 'max:365'],
            'min_tenure_months' => ['required', 'integer', 'min:0', 'max:60'],
            'deducts_balance' => ['boolean'],
            'allow_negative_balance' => ['boolean'],
            'requires_attachment' => ['boolean'],
            'attachment_required_after_days' => ['required', 'integer', 'min:0', 'max:30'],
            'min_notice_days' => ['required', 'integer', 'min:0', 'max:90'],
            'allow_retroactive' => ['boolean'],
            'max_retroactive_days' => ['required', 'integer', 'min:0', 'max:30'],
            'max_carry_over_days' => ['nullable', 'integer', 'min:0', 'max:365'],
            'carry_over_expiry_month' => ['nullable', 'integer', 'between:1,12'],
            'requires_hr_approval' => ['boolean'],
            'is_paid' => ['boolean'],
            'is_active' => ['boolean'],
        ]);

        $old = $leaveType->toArray();
        $leaveType->update([
            ...$validated,
            'code' => strtoupper(trim($validated['code'])),
        ]);

        AuditLogger::log('updated', $leaveType, $old, $leaveType->fresh()->toArray(), "Memperbarui jenis cuti/izin {$leaveType->name}");

        return back()->with('success', "Jenis {$leaveType->name} berhasil diperbarui.");
    }
}
