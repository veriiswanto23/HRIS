<?php

namespace App\Http\Controllers;

use App\Enums\UserRole;
use App\Models\Holiday;
use App\Services\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class HolidayController extends Controller
{
    public function index(Request $request): Response
    {
        $year = $request->integer('year') ?: (int) now('Asia/Jakarta')->year;

        $holidays = Holiday::query()
            ->whereYear('date', $year)
            ->orderBy('date')
            ->get();

        return Inertia::render('Leave/Holidays', [
            'year' => $year,
            'holidays' => $holidays,
            'canManage' => $request->user()->role->canManageOrganization(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        abort_unless($request->user()->role->canManageOrganization(), 403);

        $validated = $request->validate([
            'date' => ['required', 'date', Rule::unique('holidays', 'date')],
            'name' => ['required', 'string', 'max:150'],
            'type' => ['required', 'in:libur_nasional,cuti_bersama'],
            'deducts_annual_leave' => ['boolean'],
            'notes' => ['nullable', 'string', 'max:500'],
        ], [
            'date.unique' => 'Tanggal tersebut sudah terdaftar sebagai hari libur/cuti bersama.',
        ]);

        $holiday = Holiday::create([
            ...$validated,
            'deducts_annual_leave' => (bool) ($validated['deducts_annual_leave'] ?? false),
        ]);

        AuditLogger::log('created', $holiday, null, $holiday->toArray(), "Menambahkan hari libur {$holiday->name} ({$holiday->date->format('Y-m-d')})");

        return back()->with('success', "Hari libur {$holiday->name} berhasil ditambahkan.");
    }

    public function update(Request $request, Holiday $holiday): RedirectResponse
    {
        abort_unless($request->user()->role->canManageOrganization(), 403);

        $validated = $request->validate([
            'date' => ['required', 'date', Rule::unique('holidays', 'date')->ignore($holiday->id)],
            'name' => ['required', 'string', 'max:150'],
            'type' => ['required', 'in:libur_nasional,cuti_bersama'],
            'deducts_annual_leave' => ['boolean'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        $old = $holiday->toArray();
        $holiday->update([
            ...$validated,
            'deducts_annual_leave' => (bool) ($validated['deducts_annual_leave'] ?? false),
        ]);

        AuditLogger::log('updated', $holiday, $old, $holiday->fresh()->toArray(), "Memperbarui hari libur {$holiday->name}");

        return back()->with('success', "Hari libur {$holiday->name} berhasil diperbarui.");
    }

    public function destroy(Request $request, Holiday $holiday): RedirectResponse
    {
        abort_unless($request->user()->role->canManageOrganization(), 403);

        $old = $holiday->toArray();
        $name = $holiday->name;
        $holiday->delete();

        AuditLogger::log('deleted', 'Holiday', $old, null, "Menghapus hari libur {$name}");

        return back()->with('success', "Hari libur {$name} berhasil dihapus.");
    }
}
