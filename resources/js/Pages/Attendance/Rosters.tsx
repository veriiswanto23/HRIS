import React, { useMemo, useState } from 'react';
import { Link, router, useForm } from '@inertiajs/react';
import { CalendarDays, ChevronLeft, ChevronRight, Clock, Copy, Sparkles } from 'lucide-react';
import AppLayout from '@/Layouts/AppLayout';
import { Badge, Button, Card, Field, Modal, inputClass } from '@/Components/UI';
import { formatDateId, formatPeriodId } from '@/lib/format';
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
    site_schedule_type: 'shift' | 'non_shift';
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
    working_days: number[];
}

interface SiteOpt {
    id: number;
    code: string;
    name: string;
    schedule_type: 'shift' | 'non_shift';
}

function addDays(dateStr: string, days: number): string {
    const d = new Date(dateStr + 'T00:00:00Z');
    d.setUTCDate(d.getUTCDate() + days);
    return d.toISOString().slice(0, 10);
}

function shiftPillClasses(cell: RosterCell): string {
    if (cell.is_day_off) {
        return 'border-rose-200 bg-rose-50 text-rose-700';
    }
    const code = (cell.shift_code || '').toUpperCase();
    const start = cell.start_time || '';
    if (cell.is_overnight || code === 'M') {
        return 'border-indigo-200 bg-indigo-50 text-indigo-800';
    }
    if (code === 'SD' || (start && start < '05:00')) {
        return 'border-violet-200 bg-violet-50 text-violet-800';
    }
    if (code === 'P' || code === 'S1') {
        return 'border-amber-200 bg-amber-50 text-amber-900';
    }
    if (code === 'S' || code === 'S2') {
        return 'border-sky-200 bg-sky-50 text-sky-900';
    }
    return 'border-teal-200 bg-teal-50 text-teal-900';
}

function legendDotClasses(shift: ShiftOpt): string {
    const code = shift.code.toUpperCase();
    const start = shift.start_time.slice(0, 5);
    if (shift.is_overnight || code === 'M') return 'border-indigo-200 bg-indigo-50 text-indigo-800';
    if (code === 'SD' || start < '05:00') return 'border-violet-200 bg-violet-50 text-violet-800';
    if (code === 'P' || code === 'S1') return 'border-amber-200 bg-amber-50 text-amber-900';
    if (code === 'S' || code === 'S2') return 'border-sky-200 bg-sky-50 text-sky-900';
    return 'border-teal-200 bg-teal-50 text-teal-900';
}

export default function RostersPage({
    viewMode,
    month,
    weekStart,
    weekEnd,
    days,
    grid,
    sites,
    shifts,
    filters,
    canManage,
}: {
    viewMode: 'week' | 'month';
    month: string;
    weekStart: string;
    weekEnd: string;
    days: Array<{ date: string; label: string; day_num: string; month: string; is_sunday?: boolean }>;
    grid: RosterRow[];
    sites: SiteOpt[];
    shifts: ShiftOpt[];
    filters: { site_id: number | null };
    canManage: boolean;
}) {
    const [siteFilter, setSiteFilter] = useState(filters.site_id ? String(filters.site_id) : '');
    const [targetCell, setTargetCell] = useState<{ employee: RosterRow; date: string; current: RosterCell | null } | null>(null);
    const [fillOpen, setFillOpen] = useState(false);

    const form = useForm({
        employee_id: '',
        work_date: '',
        shift_id: '',
        is_day_off: false,
        notes: '',
    });

    const fillForm = useForm({
        start_date: weekStart,
        end_date: weekEnd,
        shift_id: '',
        site_id: siteFilter,
    });

    const selectedSite = useMemo(
        () => sites.find((s) => String(s.id) === siteFilter) ?? null,
        [sites, siteFilter],
    );

    const legendShifts = useMemo(() => {
        if (!siteFilter) return shifts;
        return shifts.filter((s) => String(s.site_id) === siteFilter || s.site_id === null);
    }, [shifts, siteFilter]);

    const visit = (params: { view?: 'week' | 'month'; week_start?: string; month?: string; site_id?: string }) => {
        const nextView = params.view ?? viewMode;
        const nextSite = params.site_id !== undefined ? params.site_id : siteFilter;
        router.get(
            route('rosters.index'),
            {
                view: nextView,
                week_start: nextView === 'week' ? (params.week_start ?? weekStart) : undefined,
                month: nextView === 'month' ? (params.month ?? month) : undefined,
                site_id: nextSite || undefined,
            },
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

    const openFillModal = () => {
        const defaultShift =
            legendShifts.find((s) => selectedSite?.schedule_type === 'non_shift' && s.site_id === null)
            ?? legendShifts.find((s) => selectedSite && String(s.site_id) === String(selectedSite.id))
            ?? legendShifts[0];

        fillForm.setData({
            start_date: weekStart,
            end_date: weekEnd,
            shift_id: defaultShift ? String(defaultShift.id) : '',
            site_id: siteFilter,
        });
        setFillOpen(true);
    };

    const submitFill = async (e: React.FormEvent) => {
        e.preventDefault();
        const picked = shifts.find((s) => String(s.id) === fillForm.data.shift_id);
        const ok = await confirmAction({
            title: 'Isi Otomatis Jadwal Kosong?',
            text: `Sel kosong pada ${formatDateId(fillForm.data.start_date)} – ${formatDateId(fillForm.data.end_date)} akan diisi pola ${picked ? `${picked.code} (${picked.start_time.slice(0, 5)}–${picked.end_time.slice(0, 5)})` : 'terpilih'}. Jadwal yang sudah ada tidak akan ditimpa.`,
            confirmText: 'Ya, Isi Otomatis',
            tone: 'primary',
        });
        if (!ok) return;
        fillForm.post(route('rosters.fill-regular'), {
            onSuccess: () => setFillOpen(false),
        });
    };

    const openCell = (employee: RosterRow, date: string, current: RosterCell | null) => {
        if (!canManage) return;
        setTargetCell({ employee, date, current });
        const empSiteShifts = shifts.filter((s) => employee.site_id && s.site_id === employee.site_id);
        const globalShifts = shifts.filter((s) => s.site_id === null);
        const fallbackShift =
            employee.site_schedule_type === 'shift' && empSiteShifts.length > 0
                ? empSiteShifts[0]
                : (globalShifts[0] ?? empSiteShifts[0] ?? shifts[0]);

        form.setData({
            employee_id: String(employee.employee_id),
            work_date: date,
            shift_id: current?.shift_id ? String(current.shift_id) : (fallbackShift ? String(fallbackShift.id) : ''),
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

    const targetSiteShifts = useMemo(() => {
        if (!targetCell?.employee.site_id) return [];
        return shifts.filter((s) => s.site_id === targetCell.employee.site_id);
    }, [shifts, targetCell]);

    const globalShifts = useMemo(() => shifts.filter((s) => s.site_id === null), [shifts]);
    const otherSiteShifts = useMemo(() => {
        if (!targetCell?.employee.site_id) return shifts.filter((s) => s.site_id !== null);
        return shifts.filter((s) => s.site_id !== null && s.site_id !== targetCell.employee.site_id);
    }, [shifts, targetCell]);

    const isMonth = viewMode === 'month';

    return (
        <AppLayout
            title="Jadwal / Roster Shift"
            subtitle={
                isMonth
                    ? `Tampilan Bulanan · ${formatPeriodId(month)}`
                    : `Periode ${formatDateId(weekStart)} – ${formatDateId(weekEnd)}`
            }
            actions={
                canManage ? (
                    <div className="flex flex-wrap items-center gap-2">
                        <Link
                            href={route('shifts.index', siteFilter ? { site_id: siteFilter } : undefined)}
                            className="inline-flex items-center gap-1.5 rounded-lg border border-slate-300 bg-white px-3 py-1.5 text-[12.5px] font-semibold text-slate-700 shadow-sm transition hover:bg-slate-50"
                        >
                            <Clock className="h-3.5 w-3.5" />
                            <span>Master Shift</span>
                        </Link>
                        <Button size="sm" variant="secondary" onClick={openFillModal}>
                            <Sparkles className="h-3.5 w-3.5" />
                            Isi Pola Otomatis
                        </Button>
                        {!isMonth && (
                            <Button size="sm" variant="secondary" onClick={copyPrevious}>
                                <Copy className="h-3.5 w-3.5" />
                                Salin Minggu Lalu
                            </Button>
                        )}
                    </div>
                ) : undefined
            }
        >
            <Card>
                <div className="flex flex-wrap items-center justify-between gap-3 border-b border-slate-100 p-4">
                    <div className="flex flex-wrap items-center gap-2">
                        {/* Toggle Mingguan / Bulanan */}
                        <div className="inline-flex rounded-lg border border-slate-200 bg-slate-50 p-0.5 text-[12px] font-semibold">
                            <button
                                type="button"
                                onClick={() => visit({ view: 'week' })}
                                className={`rounded-md px-2.5 py-1 transition ${
                                    !isMonth ? 'bg-white text-slate-900 shadow-sm' : 'text-slate-500 hover:text-slate-700'
                                }`}
                            >
                                Mingguan
                            </button>
                            <button
                                type="button"
                                onClick={() => visit({ view: 'month', month })}
                                className={`rounded-md px-2.5 py-1 transition ${
                                    isMonth ? 'bg-white text-slate-900 shadow-sm' : 'text-slate-500 hover:text-slate-700'
                                }`}
                            >
                                Bulanan (1–31)
                            </button>
                        </div>

                        {isMonth ? (
                            <div className="flex items-center gap-1.5">
                                <CalendarDays className="h-4 w-4 text-slate-400" />
                                <input
                                    type="month"
                                    value={month}
                                    onChange={(e) => visit({ view: 'month', month: e.target.value })}
                                    className={`${inputClass} w-44`}
                                />
                            </div>
                        ) : (
                            <div className="flex items-center gap-1.5">
                                <Button size="sm" variant="secondary" onClick={() => visit({ week_start: addDays(weekStart, -7) })}>
                                    <ChevronLeft className="h-4 w-4" />
                                </Button>
                                <span className="min-w-[190px] text-center text-[13px] font-semibold text-slate-800">
                                    {formatDateId(weekStart)} – {formatDateId(weekEnd)}
                                </span>
                                <Button size="sm" variant="secondary" onClick={() => visit({ week_start: addDays(weekStart, 7) })}>
                                    <ChevronRight className="h-4 w-4" />
                                </Button>
                            </div>
                        )}
                    </div>

                    {sites.length > 0 && (
                        <div className="flex items-center gap-2">
                            {selectedSite && (
                                <Badge tone={selectedSite.schedule_type === 'shift' ? 'brand' : 'neutral'}>
                                    {selectedSite.schedule_type === 'shift' ? 'Site Shift' : 'Non-Shift'}
                                </Badge>
                            )}
                            <select
                                value={siteFilter}
                                onChange={(e) => {
                                    setSiteFilter(e.target.value);
                                    visit({ site_id: e.target.value });
                                }}
                                className={`${inputClass} sm:w-64`}
                            >
                                <option value="">Semua Site</option>
                                {sites.map((s) => (
                                    <option key={s.id} value={s.id}>
                                        {s.name} ({s.schedule_type === 'shift' ? 'Shift' : 'Non-Shift'})
                                    </option>
                                ))}
                            </select>
                        </div>
                    )}
                </div>

                {/* Legenda Kode Shift */}
                {legendShifts.length > 0 && (
                    <div className="flex flex-wrap items-center gap-1.5 border-b border-slate-100 bg-slate-50/50 px-4 py-2.5 text-[11px]">
                        <span className="mr-1 font-semibold text-slate-500">Keterangan:</span>
                        {legendShifts.slice(0, 12).map((s) => (
                            <span
                                key={s.id}
                                className={`inline-flex items-center gap-1 rounded border px-2 py-0.5 font-medium ${legendDotClasses(s)}`}
                                title={s.name}
                            >
                                <span className="font-mono font-bold">{s.code}</span>
                                <span>
                                    {s.start_time.slice(0, 5)}–{s.end_time.slice(0, 5)}
                                    {s.is_overnight ? ' (+1)' : ''}
                                </span>
                            </span>
                        ))}
                        <span className="inline-flex items-center gap-1 rounded border border-rose-200 bg-rose-50 px-2 py-0.5 font-medium text-rose-700">
                            <span className="font-mono font-bold">L</span>
                            <span>Libur</span>
                        </span>
                    </div>
                )}

                <div className="overflow-x-auto">
                    <table className="min-w-full divide-y divide-slate-100 text-[12px]">
                        <thead className="bg-[#0f2d3e] text-left text-[10.5px] font-semibold text-white">
                            <tr>
                                <th className="sticky left-0 z-10 min-w-[200px] border-r border-white/10 bg-[#0f2d3e] px-3.5 py-2.5">
                                    Karyawan &amp; Lokasi
                                </th>
                                {days.map((d) => (
                                    <th
                                        key={d.date}
                                        className={`${isMonth ? 'min-w-[40px] px-1' : 'min-w-[104px] px-2'} py-2 text-center ${
                                            d.is_sunday ? 'bg-rose-800/80' : ''
                                        }`}
                                    >
                                        <div className="opacity-85">{d.label}</div>
                                        <div className="font-mono text-[11.5px] font-bold">
                                            {d.day_num}{!isMonth ? ` ${d.month}` : ''}
                                        </div>
                                    </th>
                                ))}
                            </tr>
                        </thead>
                        <tbody className="divide-y divide-slate-100 bg-white">
                            {grid.map((row) => (
                                <tr key={row.employee_id} className="hover:bg-slate-50/50">
                                    <td className="sticky left-0 z-10 border-r border-slate-100 bg-white px-3.5 py-2.5">
                                        <p className="font-semibold text-slate-900">{row.full_name}</p>
                                        <div className="mt-0.5 flex flex-wrap items-center gap-1.5 text-[10.5px] text-slate-500">
                                            <span>{row.site_name}</span>
                                            <span
                                                className={`rounded px-1.5 py-0.5 text-[9.5px] font-semibold ${
                                                    row.site_schedule_type === 'shift'
                                                        ? 'bg-teal-50 text-[#0f766e]'
                                                        : 'bg-slate-100 text-slate-600'
                                                }`}
                                            >
                                                {row.site_schedule_type === 'shift' ? 'Shift' : 'Non-Shift'}
                                            </span>
                                        </div>
                                    </td>
                                    {days.map((d) => {
                                        const cell = row.cells[d.date];
                                        return (
                                            <td
                                                key={d.date}
                                                className={`${isMonth ? 'px-0.5 py-1.5' : 'px-1.5 py-2'} text-center ${
                                                    d.is_sunday ? 'bg-rose-50/40' : ''
                                                }`}
                                            >
                                                <button
                                                    type="button"
                                                    disabled={!canManage}
                                                    onClick={() => openCell(row, d.date, cell)}
                                                    title={
                                                        cell
                                                            ? cell.is_day_off
                                                                ? 'Libur (L)'
                                                                : `${cell.shift_code} — ${cell.shift_name} (${cell.start_time}–${cell.end_time})`
                                                            : 'Klik untuk mengatur jadwal'
                                                    }
                                                    className={`w-full rounded-md border text-center transition ${
                                                        isMonth ? 'px-0.5 py-1.5' : 'px-2 py-2'
                                                    } ${
                                                        cell
                                                            ? shiftPillClasses(cell)
                                                            : 'border-dashed border-slate-200 bg-white text-slate-300 hover:border-slate-400'
                                                    } ${canManage ? 'cursor-pointer hover:ring-2 hover:ring-[#0d9488]/30' : 'cursor-default'}`}
                                                >
                                                    {cell ? (
                                                        cell.is_day_off ? (
                                                            <span className="font-mono text-[11px] font-bold">
                                                                {isMonth ? 'L' : 'Libur'}
                                                            </span>
                                                        ) : isMonth ? (
                                                            <span className="font-mono text-[10.5px] font-bold">{cell.shift_code}</span>
                                                        ) : (
                                                            <>
                                                                <p className="font-mono text-[11.5px] font-bold">{cell.shift_code}</p>
                                                                <p className="font-mono text-[10px] opacity-80">
                                                                    {cell.start_time}–{cell.end_time}
                                                                </p>
                                                            </>
                                                        )
                                                    ) : (
                                                        <span className="text-[10.5px]">+</span>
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

            {/* Modal Atur Jadwal 1 Sel */}
            <Modal
                open={targetCell !== null}
                onClose={() => setTargetCell(null)}
                title={targetCell ? `Atur Jadwal — ${targetCell.employee.full_name}` : ''}
                description={
                    targetCell
                        ? `${targetCell.employee.site_name} (${targetCell.employee.site_schedule_type === 'shift' ? 'Shift' : 'Non-Shift'}) · ${formatDateId(targetCell.date)}`
                        : undefined
                }
            >
                <form onSubmit={submitCell} className="space-y-4">
                    <label className="flex items-center gap-2 text-[13px] font-medium text-slate-700">
                        <input
                            type="checkbox"
                            checked={form.data.is_day_off}
                            onChange={(e) => form.setData('is_day_off', e.target.checked)}
                            className="h-4 w-4 rounded border-slate-300 text-[#0d9488]"
                        />
                        Tandai sebagai Hari Libur (L / Off)
                    </label>
                    {!form.data.is_day_off && (
                        <Field label="Pilih Shift" error={form.errors.shift_id} required>
                            <select
                                value={form.data.shift_id}
                                onChange={(e) => form.setData('shift_id', e.target.value)}
                                className={inputClass}
                            >
                                <option value="">— Pilih Shift —</option>
                                {targetSiteShifts.length > 0 && (
                                    <optgroup label={`Shift Khusus ${targetCell?.employee.site_name}`}>
                                        {targetSiteShifts.map((s) => (
                                            <option key={s.id} value={s.id}>
                                                {s.code} — {s.name} ({s.start_time.slice(0, 5)}–{s.end_time.slice(0, 5)}
                                                {s.is_overnight ? ' +1' : ''})
                                            </option>
                                        ))}
                                    </optgroup>
                                )}
                                {globalShifts.length > 0 && (
                                    <optgroup label="Umum / Non-Shift">
                                        {globalShifts.map((s) => (
                                            <option key={s.id} value={s.id}>
                                                {s.code} — {s.name} ({s.start_time.slice(0, 5)}–{s.end_time.slice(0, 5)})
                                            </option>
                                        ))}
                                    </optgroup>
                                )}
                                {otherSiteShifts.length > 0 && (
                                    <optgroup label="Shift Site Lainnya">
                                        {otherSiteShifts.map((s) => (
                                            <option key={s.id} value={s.id}>
                                                {s.code} — {s.name} ({s.start_time.slice(0, 5)}–{s.end_time.slice(0, 5)}
                                                {s.is_overnight ? ' +1' : ''})
                                            </option>
                                        ))}
                                    </optgroup>
                                )}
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

            {/* Modal Isi Pola Otomatis */}
            <Modal
                open={fillOpen}
                onClose={() => setFillOpen(false)}
                title="Isi Pola Jadwal Otomatis"
                description="Mengisi hanya sel jadwal yang masih kosong (hari di luar hari kerja shift otomatis ditandai Libur / L)."
            >
                <form onSubmit={submitFill} className="space-y-4">
                    <div className="grid grid-cols-2 gap-3">
                        <Field label="Tanggal Mulai" error={fillForm.errors.start_date} required>
                            <input
                                type="date"
                                value={fillForm.data.start_date}
                                onChange={(e) => fillForm.setData('start_date', e.target.value)}
                                className={inputClass}
                            />
                        </Field>
                        <Field label="Tanggal Selesai" error={fillForm.errors.end_date} required>
                            <input
                                type="date"
                                value={fillForm.data.end_date}
                                onChange={(e) => fillForm.setData('end_date', e.target.value)}
                                className={inputClass}
                            />
                        </Field>
                    </div>
                    <Field label="Cakupan Site" error={fillForm.errors.site_id}>
                        <select
                            value={fillForm.data.site_id}
                            onChange={(e) => fillForm.setData('site_id', e.target.value)}
                            className={inputClass}
                        >
                            <option value="">Semua Site dalam Cakupan</option>
                            {sites.map((s) => (
                                <option key={s.id} value={s.id}>
                                    {s.name} ({s.schedule_type === 'shift' ? 'Shift' : 'Non-Shift'})
                                </option>
                            ))}
                        </select>
                    </Field>
                    <Field label="Pola Shift / Jam Kerja" error={fillForm.errors.shift_id} required>
                        <select
                            value={fillForm.data.shift_id}
                            onChange={(e) => fillForm.setData('shift_id', e.target.value)}
                            className={inputClass}
                        >
                            <option value="">— Pilih Shift / Non-Shift —</option>
                            {shifts.map((s) => (
                                <option key={s.id} value={s.id}>
                                    {s.code} — {s.name} ({s.start_time.slice(0, 5)}–{s.end_time.slice(0, 5)}
                                    {s.is_overnight ? ' +1' : ''})
                                </option>
                            ))}
                        </select>
                    </Field>
                    <div className="flex justify-end gap-2 pt-2">
                        <Button variant="secondary" onClick={() => setFillOpen(false)}>Batal</Button>
                        <Button type="submit" disabled={fillForm.processing || !fillForm.data.shift_id}>
                            <Sparkles className="h-3.5 w-3.5" />
                            Isi Jadwal Kosong
                        </Button>
                    </div>
                </form>
            </Modal>
        </AppLayout>
    );
}
