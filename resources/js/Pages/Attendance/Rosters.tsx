import React, { useState } from 'react';
import { router, useForm } from '@inertiajs/react';
import { ChevronLeft, ChevronRight, Copy } from 'lucide-react';
import AppLayout from '@/Layouts/AppLayout';
import { Button, Card, Field, Modal, inputClass } from '@/Components/UI';
import { formatDateId } from '@/lib/format';
import { confirmAction } from '@/lib/swal';

interface RosterCell {
    id: number;
    shift_id: number | null;
    shift_code: string | null;
    shift_name: string | null;
    start_time: string | null;
    end_time: string | null;
    is_overnight: boolean;
    is_day_off: boolean;
    notes: string | null;
}

interface RosterRow {
    employee_id: number;
    employee_number: string;
    full_name: string;
    position_name: string | null;
    site_id: number | null;
    site_name: string;
    cells: Record<string, RosterCell | null>;
}

interface ShiftOpt {
    id: number;
    site_id: number | null;
    code: string;
    name: string;
    start_time: string;
    end_time: string;
    is_overnight: boolean;
}

function addDays(dateStr: string, days: number): string {
    const d = new Date(dateStr + 'T00:00:00Z');
    d.setUTCDate(d.getUTCDate() + days);
    return d.toISOString().slice(0, 10);
}

export default function RostersPage({
    weekStart,
    weekEnd,
    days,
    grid,
    sites,
    shifts,
    filters,
    canManage,
}: {
    weekStart: string;
    weekEnd: string;
    days: Array<{ date: string; label: string; day_num: string; month: string }>;
    grid: RosterRow[];
    sites: Array<{ id: number; code: string; name: string }>;
    shifts: ShiftOpt[];
    filters: { site_id: number | null };
    canManage: boolean;
}) {
    const [siteFilter, setSiteFilter] = useState(filters.site_id ? String(filters.site_id) : '');
    const [targetCell, setTargetCell] = useState<{ employee: RosterRow; date: string; current: RosterCell | null } | null>(null);

    const form = useForm({
        employee_id: '',
        work_date: '',
        shift_id: '',
        is_day_off: false,
        notes: '',
    });

    const navigateWeek = (offsetDays: number) => {
        router.get(
            route('rosters.index'),
            { week_start: addDays(weekStart, offsetDays), site_id: siteFilter || undefined },
            { preserveState: true, replace: true },
        );
    };

    const copyPrevious = async () => {
        const ok = await confirmAction({
            title: 'Salin Jadwal Minggu Sebelumnya?',
            text: `Jadwal akan disalin ke minggu ${formatDateId(weekStart)}. Sel yang sudah terisi tidak akan ditimpa.`,
            confirmText: 'Ya, Salin Jadwal',
            tone: 'primary',
        });
        if (!ok) return;
        router.post(route('rosters.copy'), {
            target_week_start: weekStart,
            site_id: siteFilter || null,
        });
    };

    const openCell = (employee: RosterRow, date: string, current: RosterCell | null) => {
        if (!canManage) return;
        setTargetCell({ employee, date, current });
        form.setData({
            employee_id: String(employee.employee_id),
            work_date: date,
            shift_id: current?.shift_id ? String(current.shift_id) : (shifts[0] ? String(shifts[0].id) : ''),
            is_day_off: current?.is_day_off ?? false,
            notes: current?.notes ?? '',
        });
    };

    const submitCell = (e: React.FormEvent) => {
        e.preventDefault();
        form.post(route('rosters.store'), {
            onSuccess: () => setTargetCell(null),
        });
    };

    return (
        <AppLayout
            title="Jadwal / Roster Shift"
            subtitle={`Periode ${formatDateId(weekStart)} – ${formatDateId(weekEnd)}`}
            actions={
                canManage ? (
                    <Button size="sm" variant="secondary" onClick={copyPrevious}>
                        <Copy className="h-3.5 w-3.5" />
                        Salin Minggu Lalu
                    </Button>
                ) : undefined
            }
        >
            <Card>
                <div className="flex flex-wrap items-center justify-between gap-3 border-b border-slate-100 p-4">
                    <div className="flex items-center gap-2">
                        <Button size="sm" variant="secondary" onClick={() => navigateWeek(-7)}>
                            <ChevronLeft className="h-4 w-4" />
                        </Button>
                        <span className="min-w-[200px] text-center text-[13.5px] font-semibold text-slate-800">
                            {formatDateId(weekStart)} – {formatDateId(weekEnd)}
                        </span>
                        <Button size="sm" variant="secondary" onClick={() => navigateWeek(7)}>
                            <ChevronRight className="h-4 w-4" />
                        </Button>
                    </div>
                    {sites.length > 0 && (
                        <select
                            value={siteFilter}
                            onChange={(e) => {
                                setSiteFilter(e.target.value);
                                router.get(
                                    route('rosters.index'),
                                    { week_start: weekStart, site_id: e.target.value || undefined },
                                    { preserveState: true, replace: true },
                                );
                            }}
                            className={`${inputClass} sm:w-64`}
                        >
                            <option value="">Semua Site</option>
                            {sites.map((s) => (
                                <option key={s.id} value={s.id}>{s.name}</option>
                            ))}
                        </select>
                    )}
                </div>

                <div className="overflow-x-auto">
                    <table className="min-w-full divide-y divide-slate-100 text-[12.5px]">
                        <thead className="bg-slate-50/80 text-left text-[11px] font-semibold tracking-wider text-slate-500 uppercase">
                            <tr>
                                <th className="sticky left-0 z-10 min-w-[200px] bg-slate-50 px-4 py-3">Karyawan</th>
                                {days.map((d) => (
                                    <th key={d.date} className="min-w-[110px] px-2 py-3 text-center">
                                        <div>{d.label}</div>
                                        <div className="font-mono text-[12px] text-slate-800">{d.day_num} {d.month}</div>
                                    </th>
                                ))}
                            </tr>
                        </thead>
                        <tbody className="divide-y divide-slate-100 bg-white">
                            {grid.map((row) => (
                                <tr key={row.employee_id} className="hover:bg-slate-50/40">
                                    <td className="sticky left-0 z-10 bg-white px-4 py-3 border-r border-slate-100">
                                        <p className="font-semibold text-slate-900">{row.full_name}</p>
                                        <p className="text-[11px] text-slate-500">{row.site_name}</p>
                                    </td>
                                    {days.map((d) => {
                                        const cell = row.cells[d.date];
                                        return (
                                            <td key={d.date} className="px-1.5 py-2 text-center">
                                                <button
                                                    type="button"
                                                    disabled={!canManage}
                                                    onClick={() => openCell(row, d.date, cell)}
                                                    className={`w-full rounded-lg border px-2 py-2 text-center transition-colors ${
                                                        cell
                                                            ? cell.is_day_off
                                                                ? 'border-slate-200 bg-slate-100 text-slate-500'
                                                                : cell.is_overnight
                                                                  ? 'border-indigo-200 bg-indigo-50 text-indigo-800'
                                                                  : 'border-teal-200 bg-teal-50 text-teal-900'
                                                            : 'border-dashed border-slate-200 bg-white text-slate-300 hover:border-slate-400'
                                                    } ${canManage ? 'cursor-pointer hover:ring-2 hover:ring-[#0d9488]/30' : 'cursor-default'}`}
                                                >
                                                    {cell ? (
                                                        cell.is_day_off ? (
                                                            <span className="text-[11.5px] font-medium">Libur</span>
                                                        ) : (
                                                            <>
                                                                <p className="font-mono text-[11.5px] font-bold">{cell.shift_code}</p>
                                                                <p className="font-mono text-[10.5px] opacity-80">{cell.start_time}–{cell.end_time}</p>
                                                            </>
                                                        )
                                                    ) : (
                                                        <span className="text-[11px]">+</span>
                                                    )}
                                                </button>
                                            </td>
                                        );
                                    })}
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </div>
            </Card>

            <Modal
                open={targetCell !== null}
                onClose={() => setTargetCell(null)}
                title={targetCell ? `Atur Jadwal — ${targetCell.employee.full_name}` : ''}
                description={targetCell ? `Tanggal: ${formatDateId(targetCell.date)}` : undefined}
            >
                <form onSubmit={submitCell} className="space-y-4">
                    <label className="flex items-center gap-2 text-[13px] font-medium text-slate-700">
                        <input
                            type="checkbox"
                            checked={form.data.is_day_off}
                            onChange={(e) => form.setData('is_day_off', e.target.checked)}
                            className="h-4 w-4 rounded border-slate-300 text-[#0d9488]"
                        />
                        Tandai sebagai Hari Libur (Off)
                    </label>
                    {!form.data.is_day_off && (
                        <Field label="Pilih Shift" error={form.errors.shift_id} required>
                            <select
                                value={form.data.shift_id}
                                onChange={(e) => form.setData('shift_id', e.target.value)}
                                className={inputClass}
                            >
                                <option value="">— Pilih Shift —</option>
                                {shifts.map((s) => (
                                    <option key={s.id} value={s.id}>
                                        {s.code} — {s.name} ({s.start_time.slice(0, 5)}–{s.end_time.slice(0, 5)})
                                    </option>
                                ))}
                            </select>
                        </Field>
                    )}
                    <Field label="Catatan">
                        <input value={form.data.notes} onChange={(e) => form.setData('notes', e.target.value)} className={inputClass} />
                    </Field>
                    <div className="flex justify-end gap-2 pt-2">
                        <Button variant="secondary" onClick={() => setTargetCell(null)}>Batal</Button>
                        <Button type="submit" disabled={form.processing}>Simpan Jadwal</Button>
                    </div>
                </form>
            </Modal>
        </AppLayout>
    );
}
