import React, { useState } from 'react';
import { router, useForm, usePage } from '@inertiajs/react';
import { Clock, Copy, Pencil, Plus, Search, Trash2 } from 'lucide-react';
import AppLayout from '@/Layouts/AppLayout';
import { Badge, Button, Card, EmptyState, Field, Modal, Pagination, inputClass } from '@/Components/UI';
import { confirmDelete } from '@/lib/swal';
import type { Paginated, SharedProps } from '@/types';

interface ShiftItem {
    id: number;
    site_id: number | null;
    site: { id: number; code: string; name: string; schedule_type?: 'shift' | 'non_shift' } | null;
    code: string;
    name: string;
    start_time: string;
    end_time: string;
    late_tolerance_minutes: number;
    is_overnight: boolean;
    working_days: number[];
    is_active: boolean;
    rosters_count?: number;
}

const DAY_LABELS: Array<{ num: number; label: string }> = [
    { num: 1, label: 'Sen' },
    { num: 2, label: 'Sel' },
    { num: 3, label: 'Rab' },
    { num: 4, label: 'Kam' },
    { num: 5, label: 'Jum' },
    { num: 6, label: 'Sab' },
    { num: 7, label: 'Min' },
];

function computeDurationLabel(start: string, end: string, isOvernight: boolean): string {
    const [sh, sm] = start.slice(0, 5).split(':').map(Number);
    const [eh, em] = end.slice(0, 5).split(':').map(Number);
    if (!Number.isFinite(sh) || !Number.isFinite(eh)) return '';
    let diff = (eh * 60 + em) - (sh * 60 + sm);
    if (isOvernight || diff <= 0) diff += 24 * 60;
    const hours = diff / 60;
    return Number.isInteger(hours) ? `${hours} jam` : `${hours.toFixed(1).replace('.', ',')} jam`;
}

export default function ShiftsPage({
    shifts,
    sites,
    filters,
}: {
    shifts: Paginated<ShiftItem>;
    sites: Array<{ id: number; code: string; name: string; schedule_type?: 'shift' | 'non_shift' }>;
    filters: { site_id: string | null; search: string; status: string | null };
}) {
    const canManage = usePage<SharedProps>().props.auth.user?.permissions.can_manage_organization;
    const [siteFilter, setSiteFilter] = useState(filters.site_id ?? '');
    const [search, setSearch] = useState(filters.search ?? '');
    const [statusFilter, setStatusFilter] = useState(filters.status ?? '');
    const [modalOpen, setModalOpen] = useState(false);
    const [editing, setEditing] = useState<ShiftItem | null>(null);

    const { data, setData, post, put, processing, errors, reset, clearErrors } = useForm({
        site_id: '',
        code: '',
        name: '',
        start_time: '08:00',
        end_time: '17:00',
        late_tolerance_minutes: '15',
        is_overnight: false,
        working_days: [1, 2, 3, 4, 5] as number[],
        is_active: true,
    });

    const applyFilters = (next?: { site_id?: string; search?: string; status?: string }) => {
        const s = next?.site_id !== undefined ? next.site_id : siteFilter;
        const q = next?.search !== undefined ? next.search : search;
        const st = next?.status !== undefined ? next.status : statusFilter;
        router.get(
            route('shifts.index'),
            {
                site_id: s || undefined,
                search: q.trim() || undefined,
                status: st || undefined,
            },
            { preserveState: true, replace: true },
        );
    };

    const openCreate = () => {
        clearErrors();
        setEditing(null);
        reset();
        setData({
            site_id: siteFilter && siteFilter !== 'global' ? siteFilter : '',
            code: '',
            name: '',
            start_time: '08:00',
            end_time: '17:00',
            late_tolerance_minutes: '15',
            is_overnight: false,
            working_days: [1, 2, 3, 4, 5, 6],
            is_active: true,
        });
        setModalOpen(true);
    };

    const openEdit = (s: ShiftItem) => {
        clearErrors();
        setEditing(s);
        setData({
            site_id: s.site_id ? String(s.site_id) : '',
            code: s.code,
            name: s.name,
            start_time: s.start_time.slice(0, 5),
            end_time: s.end_time.slice(0, 5),
            late_tolerance_minutes: String(s.late_tolerance_minutes),
            is_overnight: s.is_overnight,
            working_days: s.working_days || [1, 2, 3, 4, 5],
            is_active: s.is_active,
        });
        setModalOpen(true);
    };

    const openDuplicate = (s: ShiftItem) => {
        clearErrors();
        setEditing(null);
        setData({
            site_id: s.site_id ? String(s.site_id) : '',
            code: `${s.code}_COPY`,
            name: `${s.name} (Salinan)`,
            start_time: s.start_time.slice(0, 5),
            end_time: s.end_time.slice(0, 5),
            late_tolerance_minutes: String(s.late_tolerance_minutes),
            is_overnight: s.is_overnight,
            working_days: s.working_days || [1, 2, 3, 4, 5, 6],
            is_active: true,
        });
        setModalOpen(true);
    };

    const updateTime = (field: 'start_time' | 'end_time', value: string) => {
        const nextStart = field === 'start_time' ? value : data.start_time;
        const nextEnd = field === 'end_time' ? value : data.end_time;
        const autoOvernight = Boolean(nextStart && nextEnd && nextEnd <= nextStart);
        setData((prev) => ({
            ...prev,
            [field]: value,
            is_overnight: autoOvernight,
        }));
    };

    const toggleDay = (num: number) => {
        const next = data.working_days.includes(num)
            ? data.working_days.filter((d) => d !== num)
            : [...data.working_days, num].sort();
        setData('working_days', next);
    };

    const handleSubmit = (e: React.FormEvent) => {
        e.preventDefault();
        if (editing) {
            put(route('shifts.update', editing.id), { onSuccess: () => setModalOpen(false) });
        } else {
            post(route('shifts.store'), { onSuccess: () => setModalOpen(false) });
        }
    };

    const handleDelete = async (s: ShiftItem) => {
        const ok = await confirmDelete({
            itemName: s.name,
            actionLabel: s.rosters_count && s.rosters_count > 0 ? 'Nonaktifkan shift' : 'Hapus shift',
            text:
                s.rosters_count && s.rosters_count > 0
                    ? `Shift ini sudah dipakai pada ${s.rosters_count} jadwal, sehingga akan dinonaktifkan tanpa menghapus riwayat.`
                    : 'Shift belum pernah dipakai pada jadwal dan akan dihapus dari daftar aktif.',
            confirmText: s.rosters_count && s.rosters_count > 0 ? 'Ya, Nonaktifkan' : 'Ya, Hapus',
        });
        if (ok) {
            router.delete(route('shifts.destroy', s.id));
        }
    };

    return (
        <AppLayout
            title="Master Shift"
            subtitle="Kelola seluruh kode shift, jam masuk/pulang (termasuk dini hari & lintas hari), toleransi terlambat, dan hari kerja per site atau global."
            actions={
                canManage ? (
                    <Button size="sm" onClick={openCreate}>
                        <Plus className="h-4 w-4" />
                        Tambah Shift
                    </Button>
                ) : undefined
            }
        >
            <Card>
                <div className="flex flex-col gap-2.5 border-b border-slate-100 p-4 sm:flex-row sm:flex-wrap sm:items-center">
                    <form
                        onSubmit={(e) => {
                            e.preventDefault();
                            applyFilters();
                        }}
                        className="relative flex-1 sm:max-w-xs"
                    >
                        <Search className="absolute top-1/2 left-3 h-4 w-4 -translate-y-1/2 text-slate-400" />
                        <input
                            value={search}
                            onChange={(e) => setSearch(e.target.value)}
                            placeholder="Cari kode atau nama shift..."
                            className={`${inputClass} pl-9`}
                        />
                    </form>

                    <select
                        value={siteFilter}
                        onChange={(e) => {
                            setSiteFilter(e.target.value);
                            applyFilters({ site_id: e.target.value });
                        }}
                        className={`${inputClass} sm:w-64`}
                    >
                        <option value="">Semua Shift (Global &amp; Site)</option>
                        <option value="global">Hanya Global (Non-Shift / Umum)</option>
                        {sites.map((s) => (
                            <option key={s.id} value={s.id}>
                                {s.name} ({s.schedule_type === 'shift' ? 'Shift' : 'Non-Shift'})
                            </option>
                        ))}
                    </select>

                    <select
                        value={statusFilter}
                        onChange={(e) => {
                            setStatusFilter(e.target.value);
                            applyFilters({ status: e.target.value });
                        }}
                        className={`${inputClass} sm:w-40`}
                    >
                        <option value="">Semua Status</option>
                        <option value="active">Aktif</option>
                        <option value="inactive">Nonaktif</option>
                    </select>
                </div>

                {shifts.data.length === 0 ? (
                    <EmptyState
                        icon={Clock}
                        title="Belum ada master shift"
                        description="Tambahkan pola shift kerja untuk mulai menyusun roster per site."
                    />
                ) : (
                    <div className="overflow-x-auto">
                        <table className="min-w-full divide-y divide-slate-100 text-[13px]">
                            <thead className="bg-slate-50/70 text-left text-[11.5px] font-semibold tracking-wider text-slate-500 uppercase">
                                <tr>
                                    <th className="px-5 py-3">Kode &amp; Nama</th>
                                    <th className="px-5 py-3">Cakupan Site</th>
                                    <th className="px-5 py-3">Jam Kerja &amp; Durasi</th>
                                    <th className="px-5 py-3 text-center">Toleransi</th>
                                    <th className="px-5 py-3">Hari Kerja</th>
                                    <th className="px-5 py-3 text-center">Dipakai</th>
                                    <th className="px-5 py-3">Status</th>
                                    {canManage && <th className="px-5 py-3 text-right">Aksi</th>}
                                </tr>
                            </thead>
                            <tbody className="divide-y divide-slate-100 bg-white">
                                {shifts.data.map((s) => (
                                    <tr key={s.id} className="hover:bg-slate-50/60">
                                        <td className="px-5 py-3.5">
                                            <div className="flex flex-wrap items-center gap-2">
                                                <span className="rounded bg-slate-100 px-1.5 py-0.5 font-mono text-[11.5px] font-bold text-slate-800">
                                                    {s.code}
                                                </span>
                                                <span className="font-semibold text-slate-900">{s.name}</span>
                                                {s.is_overnight && <Badge tone="brand">Lintas Hari</Badge>}
                                                {!s.is_overnight && s.start_time.slice(0, 5) < '05:00' && (
                                                    <Badge tone="info">Dini Hari</Badge>
                                                )}
                                            </div>
                                        </td>
                                        <td className="px-5 py-3.5 text-slate-600">
                                            {s.site ? (
                                                <span>{s.site.name}</span>
                                            ) : (
                                                <Badge tone="info">Global (Non-Shift / Umum)</Badge>
                                            )}
                                        </td>
                                        <td className="px-5 py-3.5 whitespace-nowrap">
                                            <p className="font-mono text-[12.5px] font-semibold text-slate-800 tabular-nums">
                                                {s.start_time.slice(0, 5)} – {s.end_time.slice(0, 5)} WIB
                                            </p>
                                            <p className="text-[11px] text-slate-500">
                                                {computeDurationLabel(s.start_time, s.end_time, s.is_overnight)}
                                            </p>
                                        </td>
                                        <td className="px-5 py-3.5 text-center tabular-nums text-slate-700">
                                            {s.late_tolerance_minutes} mnt
                                        </td>
                                        <td className="px-5 py-3.5">
                                            <div className="flex flex-wrap gap-1">
                                                {DAY_LABELS.filter((d) => s.working_days?.includes(d.num)).map((d) => (
                                                    <span
                                                        key={d.num}
                                                        className="rounded bg-slate-100 px-1.5 py-0.5 text-[11px] font-medium text-slate-700"
                                                    >
                                                        {d.label}
                                                    </span>
                                                ))}
                                            </div>
                                        </td>
                                        <td className="px-5 py-3.5 text-center text-[12px] tabular-nums text-slate-600">
                                            {s.rosters_count ?? 0} jadwal
                                        </td>
                                        <td className="px-5 py-3.5">
                                            <Badge tone={s.is_active ? 'success' : 'neutral'}>
                                                {s.is_active ? 'Aktif' : 'Nonaktif'}
                                            </Badge>
                                        </td>
                                        {canManage && (
                                            <td className="px-5 py-3.5 text-right whitespace-nowrap">
                                                <div className="inline-flex gap-1">
                                                    <button
                                                        type="button"
                                                        onClick={() => openDuplicate(s)}
                                                        title="Duplikat shift ini ke site/kode lain"
                                                        className="rounded-lg p-1.5 text-slate-500 hover:bg-teal-50 hover:text-[#0f766e]"
                                                    >
                                                        <Copy className="h-4 w-4" />
                                                    </button>
                                                    <button
                                                        type="button"
                                                        onClick={() => openEdit(s)}
                                                        title="Ubah shift"
                                                        className="rounded-lg p-1.5 text-slate-500 hover:bg-slate-100 hover:text-slate-800"
                                                    >
                                                        <Pencil className="h-4 w-4" />
                                                    </button>
                                                    <button
                                                        type="button"
                                                        onClick={() => handleDelete(s)}
                                                        title="Hapus / nonaktifkan shift"
                                                        className="rounded-lg p-1.5 text-slate-500 hover:bg-rose-50 hover:text-rose-600"
                                                    >
                                                        <Trash2 className="h-4 w-4" />
                                                    </button>
                                                </div>
                                            </td>
                                        )}
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                )}
                <Pagination links={shifts.links} from={shifts.from} to={shifts.to} total={shifts.total} />
            </Card>

            <Modal
                open={modalOpen}
                onClose={() => setModalOpen(false)}
                title={editing ? `Ubah Master Shift — ${editing.code}` : 'Tambah Master Shift Baru'}
                description="Perubahan jam masuk/pulang dan toleransi langsung dipakai pada jadwal & perhitungan keterlambatan berikutnya."
                maxWidth="xl"
            >
                <form onSubmit={handleSubmit} className="space-y-4">
                    <Field label="Site (Opsional)" hint="Kosongkan agar shift bersifat Global (bisa dipakai di semua site).">
                        <select value={data.site_id} onChange={(e) => setData('site_id', e.target.value)} className={inputClass}>
                            <option value="">— Global (Semua Site) —</option>
                            {sites.map((s) => (
                                <option key={s.id} value={s.id}>
                                    {s.name} ({s.schedule_type === 'shift' ? 'Shift' : 'Non-Shift'})
                                </option>
                            ))}
                        </select>
                    </Field>
                    <div className="grid grid-cols-1 gap-4 sm:grid-cols-3">
                        <Field label="Kode" error={errors.code} required>
                            <input
                                value={data.code}
                                onChange={(e) => setData('code', e.target.value.toUpperCase())}
                                placeholder="SD / P / S / M"
                                className={`${inputClass} font-mono`}
                            />
                        </Field>
                        <div className="sm:col-span-2">
                            <Field label="Nama Shift" error={errors.name} required>
                                <input
                                    value={data.name}
                                    onChange={(e) => setData('name', e.target.value)}
                                    placeholder="Shift Dini Hari (Perak)"
                                    className={inputClass}
                                />
                            </Field>
                        </div>
                    </div>
                    <div className="grid grid-cols-1 gap-4 sm:grid-cols-3">
                        <Field label="Jam Masuk (WIB)" error={errors.start_time} required>
                            <input
                                type="time"
                                value={data.start_time}
                                onChange={(e) => updateTime('start_time', e.target.value)}
                                className={inputClass}
                            />
                        </Field>
                        <Field label="Jam Pulang (WIB)" error={errors.end_time} required>
                            <input
                                type="time"
                                value={data.end_time}
                                onChange={(e) => updateTime('end_time', e.target.value)}
                                className={inputClass}
                            />
                        </Field>
                        <Field label="Toleransi Terlambat (mnt)" error={errors.late_tolerance_minutes} required>
                            <input
                                type="number"
                                min={0}
                                max={180}
                                value={data.late_tolerance_minutes}
                                onChange={(e) => setData('late_tolerance_minutes', e.target.value)}
                                className={inputClass}
                            />
                        </Field>
                    </div>
                    <p className="rounded-lg bg-slate-50 px-3 py-2 text-[12px] text-slate-600">
                        Durasi kerja:{' '}
                        <strong className="text-slate-900">
                            {computeDurationLabel(data.start_time, data.end_time, data.is_overnight)}
                        </strong>
                        {data.is_overnight && (
                            <span className="ml-2 text-indigo-700">· Terdeteksi shift malam lintas hari (pulang besok).</span>
                        )}
                        {!data.is_overnight && data.start_time < '05:00' && (
                            <span className="ml-2 text-sky-700">· Shift dini hari (absen masuk &amp; pulang di hari yang sama).</span>
                        )}
                    </p>
                    <Field label="Hari Kerja Aktif" error={errors.working_days} required>
                        <div className="flex flex-wrap gap-2">
                            {DAY_LABELS.map((d) => {
                                const selected = data.working_days.includes(d.num);
                                return (
                                    <button
                                        key={d.num}
                                        type="button"
                                        onClick={() => toggleDay(d.num)}
                                        className={`rounded-lg border px-3 py-1.5 text-[12.5px] font-medium transition-colors ${
                                            selected
                                                ? 'border-[#0f2d3e] bg-[#0f2d3e] text-white'
                                                : 'border-slate-300 bg-white text-slate-600 hover:bg-slate-50'
                                        }`}
                                    >
                                        {d.label}
                                    </button>
                                );
                            })}
                        </div>
                    </Field>
                    <div className="flex flex-wrap gap-5 pt-1">
                        <label className="flex items-center gap-2 text-[13px] text-slate-700">
                            <input
                                type="checkbox"
                                checked={data.is_overnight}
                                onChange={(e) => setData('is_overnight', e.target.checked)}
                                className="h-4 w-4 rounded border-slate-300 text-[#0d9488]"
                            />
                            Shift malam (pulang keesokan hari)
                        </label>
                        <label className="flex items-center gap-2 text-[13px] text-slate-700">
                            <input
                                type="checkbox"
                                checked={data.is_active}
                                onChange={(e) => setData('is_active', e.target.checked)}
                                className="h-4 w-4 rounded border-slate-300 text-[#0d9488]"
                            />
                            Shift aktif
                        </label>
                    </div>
                    <div className="flex justify-end gap-2 pt-3">
                        <Button variant="secondary" onClick={() => setModalOpen(false)}>Batal</Button>
                        <Button type="submit" disabled={processing}>{processing ? 'Menyimpan...' : 'Simpan Shift'}</Button>
                    </div>
                </form>
            </Modal>
        </AppLayout>
    );
}
