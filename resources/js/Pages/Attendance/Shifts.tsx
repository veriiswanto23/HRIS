import React, { useState } from 'react';
import { router, useForm, usePage } from '@inertiajs/react';
import { Clock, Pencil, Plus, Trash2 } from 'lucide-react';
import AppLayout from '@/Layouts/AppLayout';
import { Badge, Button, Card, EmptyState, Field, Modal, Pagination, inputClass } from '@/Components/UI';
import type { Paginated, SharedProps } from '@/types';
import { confirmDelete } from '@/lib/swal';

interface ShiftItem {
    id: number;
    site_id: number | null;
    site: { id: number; code: string; name: string } | null;
    code: string;
    name: string;
    start_time: string;
    end_time: string;
    late_tolerance_minutes: number;
    is_overnight: boolean;
    working_days: number[];
    is_active: boolean;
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

export default function ShiftsPage({
    shifts,
    sites,
    filters,
}: {
    shifts: Paginated<ShiftItem>;
    sites: Array<{ id: number; code: string; name: string }>;
    filters: { site_id: number | null };
}) {
    const canManage = usePage<SharedProps>().props.auth.user?.permissions.can_manage_organization;
    const [siteFilter, setSiteFilter] = useState(filters.site_id ? String(filters.site_id) : '');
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

    const openCreate = () => {
        clearErrors();
        setEditing(null);
        reset();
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
            actionLabel: 'Hapus / nonaktifkan shift',
            text: 'Shift akan dinonaktifkan dari penjadwalan baru, sementara jadwal lama tetap tercatat.',
            confirmText: 'Ya, Hapus',
        });
        if (ok) {
            router.delete(route('shifts.destroy', s.id));
        }
    };

    return (
        <AppLayout
            title="Master Shift"
            subtitle="Pengaturan jam masuk, jam pulang, toleransi terlambat, dan shift malam per site atau global."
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
                <div className="flex flex-wrap items-center gap-2 border-b border-slate-100 p-4">
                    <select
                        value={siteFilter}
                        onChange={(e) => {
                            setSiteFilter(e.target.value);
                            router.get(route('shifts.index'), { site_id: e.target.value || undefined }, { preserveState: true, replace: true });
                        }}
                        className={`${inputClass} sm:w-64`}
                    >
                        <option value="">Semua Shift (Global &amp; Site)</option>
                        {sites.map((s) => (
                            <option key={s.id} value={s.id}>{s.name}</option>
                        ))}
                    </select>
                </div>

                {shifts.data.length === 0 ? (
                    <EmptyState icon={Clock} title="Belum ada master shift" description="Tambahkan pola shift kerja untuk mulai menyusun roster." />
                ) : (
                    <div className="overflow-x-auto">
                        <table className="min-w-full divide-y divide-slate-100 text-[13px]">
                            <thead className="bg-slate-50/70 text-left text-[11.5px] font-semibold tracking-wider text-slate-500 uppercase">
                                <tr>
                                    <th className="px-5 py-3">Kode &amp; Nama</th>
                                    <th className="px-5 py-3">Cakupan Site</th>
                                    <th className="px-5 py-3">Jam Kerja</th>
                                    <th className="px-5 py-3 text-center">Toleransi</th>
                                    <th className="px-5 py-3">Hari Kerja</th>
                                    <th className="px-5 py-3">Status</th>
                                    {canManage && <th className="px-5 py-3 text-right">Aksi</th>}
                                </tr>
                            </thead>
                            <tbody className="divide-y divide-slate-100 bg-white">
                                {shifts.data.map((s) => (
                                    <tr key={s.id} className="hover:bg-slate-50/60">
                                        <td className="px-5 py-3.5">
                                            <div className="flex flex-wrap items-center gap-2">
                                                <span className="font-semibold text-slate-900">{s.name}</span>
                                                {s.is_overnight && <Badge tone="brand">Lintas Hari</Badge>}
                                                {!s.is_overnight && s.start_time.slice(0, 5) < '05:00' && <Badge tone="info">Dini Hari</Badge>}
                                            </div>
                                            <p className="font-mono text-[11.5px] text-slate-500">{s.code}</p>
                                        </td>
                                        <td className="px-5 py-3.5 text-slate-600">
                                            {s.site ? s.site.name : <Badge tone="info">Global</Badge>}
                                        </td>
                                        <td className="px-5 py-3.5 font-mono text-[12.5px] whitespace-nowrap tabular-nums text-slate-800">
                                            {s.start_time.slice(0, 5)} – {s.end_time.slice(0, 5)} WIB
                                        </td>
                                        <td className="px-5 py-3.5 text-center tabular-nums text-slate-700">
                                            {s.late_tolerance_minutes} mnt
                                        </td>
                                        <td className="px-5 py-3.5">
                                            <div className="flex flex-wrap gap-1">
                                                {DAY_LABELS.filter((d) => s.working_days?.includes(d.num)).map((d) => (
                                                    <span key={d.num} className="rounded bg-slate-100 px-1.5 py-0.5 text-[11px] font-medium text-slate-700">
                                                        {d.label}
                                                    </span>
                                                ))}
                                            </div>
                                        </td>
                                        <td className="px-5 py-3.5">
                                            <Badge tone={s.is_active ? 'success' : 'neutral'}>
                                                {s.is_active ? 'Aktif' : 'Nonaktif'}
                                            </Badge>
                                        </td>
                                        {canManage && (
                                            <td className="px-5 py-3.5 text-right whitespace-nowrap">
                                                <div className="inline-flex gap-1">
                                                    <button type="button" onClick={() => openEdit(s)} className="rounded-lg p-1.5 text-slate-500 hover:bg-slate-100 hover:text-slate-800">
                                                        <Pencil className="h-4 w-4" />
                                                    </button>
                                                    <button type="button" onClick={() => handleDelete(s)} className="rounded-lg p-1.5 text-slate-500 hover:bg-rose-50 hover:text-rose-600">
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

            <Modal open={modalOpen} onClose={() => setModalOpen(false)} title={editing ? 'Ubah Shift' : 'Tambah Shift Baru'} maxWidth="xl">
                <form onSubmit={handleSubmit} className="space-y-4">
                    <Field label="Site (Opsional)" hint="Kosongkan agar shift dapat digunakan di seluruh site.">
                        <select value={data.site_id} onChange={(e) => setData('site_id', e.target.value)} className={inputClass}>
                            <option value="">— Global (Semua Site) —</option>
                            {sites.map((s) => (
                                <option key={s.id} value={s.id}>{s.name}</option>
                            ))}
                        </select>
                    </Field>
                    <div className="grid grid-cols-1 gap-4 sm:grid-cols-3">
                        <Field label="Kode" error={errors.code} required>
                            <input value={data.code} onChange={(e) => setData('code', e.target.value.toUpperCase())} placeholder="PAGI" className={`${inputClass} font-mono`} />
                        </Field>
                        <div className="sm:col-span-2">
                            <Field label="Nama Shift" error={errors.name} required>
                                <input value={data.name} onChange={(e) => setData('name', e.target.value)} className={inputClass} />
                            </Field>
                        </div>
                    </div>
                    <div className="grid grid-cols-1 gap-4 sm:grid-cols-3">
                        <Field label="Jam Masuk (WIB)" error={errors.start_time} required>
                            <input type="time" value={data.start_time} onChange={(e) => setData('start_time', e.target.value)} className={inputClass} />
                        </Field>
                        <Field label="Jam Pulang (WIB)" error={errors.end_time} required>
                            <input type="time" value={data.end_time} onChange={(e) => setData('end_time', e.target.value)} className={inputClass} />
                        </Field>
                        <Field label="Toleransi Terlambat (mnt)" error={errors.late_tolerance_minutes} required>
                            <input type="number" min={0} max={180} value={data.late_tolerance_minutes} onChange={(e) => setData('late_tolerance_minutes', e.target.value)} className={inputClass} />
                        </Field>
                    </div>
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
                            <input type="checkbox" checked={data.is_overnight} onChange={(e) => setData('is_overnight', e.target.checked)} className="h-4 w-4 rounded border-slate-300 text-[#0d9488]" />
                            Shift malam (pulang keesokan hari)
                        </label>
                        <label className="flex items-center gap-2 text-[13px] text-slate-700">
                            <input type="checkbox" checked={data.is_active} onChange={(e) => setData('is_active', e.target.checked)} className="h-4 w-4 rounded border-slate-300 text-[#0d9488]" />
                            Shift aktif
                        </label>
                    </div>
                    <div className="flex justify-end gap-2 pt-3">
                        <Button variant="secondary" onClick={() => setModalOpen(false)}>Batal</Button>
                        <Button type="submit" disabled={processing}>{processing ? 'Menyimpan...' : 'Simpan'}</Button>
                    </div>
                </form>
            </Modal>
        </AppLayout>
    );
}
