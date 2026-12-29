import React, { useState } from 'react';
import { router, useForm } from '@inertiajs/react';
import { Clock, Lock, Plus } from 'lucide-react';
import AppLayout from '@/Layouts/AppLayout';
import { Badge, Button, Card, EmptyState, Field, Modal, Pagination, inputClass } from '@/Components/UI';
import { formatDateId } from '@/lib/format';
import type { Paginated } from '@/types';
import { confirmAction, promptText } from '@/lib/swal';

interface OvertimeItem {
    id: number;
    employee_number: string | null;
    employee_name: string | null;
    work_date: string;
    category: string;
    planned_start: string;
    planned_end: string;
    planned_minutes: number;
    actual_minutes: number | null;
    diff_minutes: number | null;
    approved_minutes: number | null;
    compensation_type: 'uang' | 'ganti_libur';
    reason: string;
    status: string;
    current_step: string;
    is_locked: boolean;
    can_approve_now: boolean;
}

export default function OvertimeIndex({
    period,
    isLockedPeriod,
    requests,
    canSubmit,
    canLockPeriod,
}: {
    period: string;
    isLockedPeriod: boolean;
    requests: Paginated<OvertimeItem>;
    canSubmit: boolean;
    canLockPeriod: boolean;
}) {
    const [open, setOpen] = useState(false);
    const [selectedPeriod, setSelectedPeriod] = useState(period);

    const form = useForm({
        work_date: new Date(Date.now() + 86400000).toISOString().slice(0, 10),
        start_time: '17:00',
        end_time: '19:00',
        compensation_type: 'uang' as 'uang' | 'ganti_libur',
        reason: '',
    });

    const submit = (e: React.FormEvent) => {
        e.preventDefault();
        form.post(route('overtimes.store'), {
            onSuccess: () => {
                setOpen(false);
                form.reset('reason');
            },
        });
    };

    const decide = async (item: OvertimeItem, decision: 'disetujui' | 'ditolak') => {
        const notes = await promptText({
            title: decision === 'disetujui' ? 'Setujui Pengajuan Lembur?' : 'Tolak Pengajuan Lembur?',
            inputPlaceholder: 'Catatan keputusan (opsional)...',
            confirmText: decision === 'disetujui' ? 'Ya, Setujui' : 'Ya, Tolak',
            tone: decision === 'disetujui' ? 'primary' : 'danger',
        });
        if (notes === null) return;
        router.post(route('overtimes.decide', item.id), { decision, notes });
    };

    const lockPeriod = async () => {
        const ok = await confirmAction({
            title: `Kunci Periode Lembur ${selectedPeriod}?`,
            text: 'Setelah terkunci, jam lembur sah pada periode ini tidak dapat diubah kembali.',
            confirmText: 'Ya, Kunci Periode',
            icon: 'warning',
            tone: 'warning',
        });
        if (!ok) return;
        router.post(route('overtimes.lock'), { period_month: selectedPeriod });
    };

    const statusTone = (st: string): 'success' | 'warning' | 'danger' | 'info' | 'neutral' => {
        if (st === 'disetujui') return 'success';
        if (st === 'ditolak') return 'danger';
        if (st === 'menunggu_hr') return 'info';
        return 'warning';
    };

    return (
        <AppLayout
            title="Lembur"
            subtitle="Wajib diajukan sebelum lembur (maks. 4 jam/hari & 18 jam/minggu), kompensasi uang atau ganti libur (TOIL)."
            actions={
                <div className="flex items-center gap-2">
                    {canLockPeriod && !isLockedPeriod && (
                        <Button size="sm" variant="secondary" onClick={lockPeriod}>
                            <Lock className="h-3.5 w-3.5" />
                            Kunci Periode
                        </Button>
                    )}
                    {canSubmit && !isLockedPeriod && (
                        <Button size="sm" onClick={() => setOpen(true)}>
                            <Plus className="h-4 w-4" />
                            Ajukan Lembur
                        </Button>
                    )}
                </div>
            }
        >
            <Card>
                <div className="flex flex-wrap items-center justify-between gap-3 border-b border-slate-100 p-4">
                    <div className="flex items-center gap-2">
                        <input
                            type="month"
                            value={selectedPeriod}
                            onChange={(e) => {
                                setSelectedPeriod(e.target.value);
                                router.get(route('overtimes.index'), { period: e.target.value }, { preserveState: true, replace: true });
                            }}
                            className={`${inputClass} w-44`}
                        />
                        {isLockedPeriod && (
                            <Badge tone="brand">
                                <Lock className="h-3 w-3" />
                                Periode Terkunci
                            </Badge>
                        )}
                    </div>
                </div>

                {requests.data.length === 0 ? (
                    <EmptyState icon={Clock} title="Belum ada pengajuan lembur" description={`Tidak ada catatan lembur pada periode ${period}.`} />
                ) : (
                    <div className="overflow-x-auto">
                        <table className="min-w-full divide-y divide-slate-100 text-[13px]">
                            <thead className="bg-slate-50/70 text-left text-[11.5px] font-semibold tracking-wider text-slate-500 uppercase">
                                <tr>
                                    <th className="px-5 py-3">Karyawan</th>
                                    <th className="px-5 py-3">Tanggal &amp; Kategori</th>
                                    <th className="px-5 py-3 text-center">Rencana / Aktual / Sah</th>
                                    <th className="px-5 py-3">Kompensasi</th>
                                    <th className="px-5 py-3">Status</th>
                                    <th className="px-5 py-3 text-right">Aksi</th>
                                </tr>
                            </thead>
                            <tbody className="divide-y divide-slate-100 bg-white">
                                {requests.data.map((ot) => (
                                    <tr key={ot.id}>
                                        <td className="px-5 py-3.5">
                                            <p className="font-semibold text-slate-900">{ot.employee_name}</p>
                                            <p className="font-mono text-[11.5px] text-slate-500">{ot.employee_number}</p>
                                        </td>
                                        <td className="px-5 py-3.5 whitespace-nowrap">
                                            <p className="font-medium text-slate-800">{formatDateId(ot.work_date)} ({ot.planned_start}–{ot.planned_end})</p>
                                            <p className="text-[11.5px] text-slate-500">{ot.category.replace(/_/g, ' ')}</p>
                                        </td>
                                        <td className="px-5 py-3.5 text-center font-mono text-[12px] tabular-nums">
                                            <span>{ot.planned_minutes} m</span>
                                            <span className="text-slate-400"> / </span>
                                            <span>{ot.actual_minutes !== null ? `${ot.actual_minutes} m` : '—'}</span>
                                            <span className="text-slate-400"> / </span>
                                            <span className="font-bold text-[#0f766e]">
                                                {ot.approved_minutes !== null ? `${ot.approved_minutes} m` : '—'}
                                            </span>
                                            {ot.diff_minutes !== null && ot.diff_minutes !== 0 && (
                                                <p className="text-[11px] text-amber-700">Selisih: {ot.diff_minutes > 0 ? '+' : ''}{ot.diff_minutes} m</p>
                                            )}
                                        </td>
                                        <td className="px-5 py-3.5">
                                            <Badge tone={ot.compensation_type === 'uang' ? 'info' : 'brand'}>
                                                {ot.compensation_type === 'uang' ? 'Uang Lembur' : 'Ganti Libur (TOIL)'}
                                            </Badge>
                                        </td>
                                        <td className="px-5 py-3.5 whitespace-nowrap">
                                            <Badge tone={statusTone(ot.status)}>{ot.status.replace(/_/g, ' ')}</Badge>
                                            {ot.is_locked && <Lock className="ml-1 inline h-3 w-3 text-slate-500" />}
                                        </td>
                                        <td className="px-5 py-3.5 text-right whitespace-nowrap">
                                            {ot.can_approve_now ? (
                                                <div className="inline-flex gap-1.5">
                                                    <Button size="sm" onClick={() => decide(ot, 'disetujui')}>Setujui</Button>
                                                    <Button size="sm" variant="danger" onClick={() => decide(ot, 'ditolak')}>Tolak</Button>
                                                </div>
                                            ) : (
                                                <span className="text-[12px] text-slate-400">—</span>
                                            )}
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                )}
                <Pagination links={requests.links} from={requests.from} to={requests.to} total={requests.total} />
            </Card>

            <Modal open={open} onClose={() => setOpen(false)} title="Ajukan Lembur (Sebelum Kejadian)">
                <form onSubmit={submit} className="space-y-4">
                    <Field label="Tanggal Lembur" error={form.errors.work_date} required>
                        <input type="date" value={form.data.work_date} onChange={(e) => form.setData('work_date', e.target.value)} className={inputClass} />
                    </Field>
                    <div className="grid grid-cols-2 gap-4">
                        <Field label="Jam Mulai (WIB)" error={(form.errors as Record<string, string>).planned_start || form.errors.start_time} required>
                            <input type="time" value={form.data.start_time} onChange={(e) => form.setData('start_time', e.target.value)} className={inputClass} />
                        </Field>
                        <Field label="Jam Selesai (WIB)" error={(form.errors as Record<string, string>).planned_end || form.errors.end_time} required>
                            <input type="time" value={form.data.end_time} onChange={(e) => form.setData('end_time', e.target.value)} className={inputClass} />
                        </Field>
                    </div>
                    <Field label="Pilihan Kompensasi" required>
                        <select value={form.data.compensation_type} onChange={(e) => form.setData('compensation_type', e.target.value as 'uang' | 'ganti_libur')} className={inputClass}>
                            <option value="uang">Uang Lembur (dihitung di Payroll Tahap 4)</option>
                            <option value="ganti_libur">Ganti Libur (TOIL)</option>
                        </select>
                    </Field>
                    <Field label="Alasan / Pekerjaan Lembur" error={form.errors.reason} required>
                        <textarea rows={3} value={form.data.reason} onChange={(e) => form.setData('reason', e.target.value)} className={inputClass} />
                    </Field>
                    <div className="flex justify-end gap-2 pt-2">
                        <Button variant="secondary" onClick={() => setOpen(false)}>Batal</Button>
                        <Button type="submit" disabled={form.processing}>Kirim Pengajuan</Button>
                    </div>
                </form>
            </Modal>
        </AppLayout>
    );
}
