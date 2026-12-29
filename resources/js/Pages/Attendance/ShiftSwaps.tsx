import React, { useState } from 'react';
import { router, useForm } from '@inertiajs/react';
import { ArrowLeftRight, Plus } from 'lucide-react';
import AppLayout from '@/Layouts/AppLayout';
import { Badge, Button, Card, EmptyState, Field, Modal, Pagination, inputClass } from '@/Components/UI';
import { formatDateId } from '@/lib/format';
import type { Paginated } from '@/types';
import { promptText } from '@/lib/swal';

interface SwapItem {
    id: number;
    requester: { id: number; employee_number: string; full_name: string };
    target: { id: number; employee_number: string; full_name: string };
    requester_roster: { id: number; work_date: string; shift?: { code: string; name: string } | null };
    target_roster: { id: number; work_date: string; shift?: { code: string; name: string } | null };
    reason: string;
    status: 'menunggu' | 'disetujui' | 'ditolak' | 'dibatalkan';
    reviewer?: { id: number; name: string } | null;
    review_notes: string | null;
}

interface RosterOpt {
    id: number;
    work_date: string;
    employee?: { full_name: string };
    shift?: { code: string; name: string; start_time: string; end_time: string } | null;
}

export default function ShiftSwapsPage({
    swaps,
    myUpcomingRosters,
    colleagueRosters,
    canApprove,
}: {
    swaps: Paginated<SwapItem>;
    myUpcomingRosters: RosterOpt[];
    colleagueRosters: RosterOpt[];
    canApprove: boolean;
}) {
    const [open, setOpen] = useState(false);
    const form = useForm({
        requester_roster_id: '',
        target_roster_id: '',
        reason: '',
    });

    const submit = (e: React.FormEvent) => {
        e.preventDefault();
        form.post(route('shift-swaps.store'), {
            onSuccess: () => {
                setOpen(false);
                form.reset();
            },
        });
    };

    const review = async (id: number, decision: 'disetujui' | 'ditolak') => {
        const notes = await promptText({
            title: decision === 'disetujui' ? 'Setujui Tukar Shift?' : 'Tolak Tukar Shift?',
            inputPlaceholder: 'Catatan tinjauan (opsional)...',
            confirmText: decision === 'disetujui' ? 'Ya, Setujui' : 'Ya, Tolak',
            tone: decision === 'disetujui' ? 'primary' : 'danger',
        });
        if (notes === null) return;
        router.post(route('shift-swaps.review', id), { decision, review_notes: notes });
    };

    const tone = (st: string): 'warning' | 'success' | 'danger' | 'neutral' => {
        if (st === 'disetujui') return 'success';
        if (st === 'ditolak') return 'danger';
        if (st === 'menunggu') return 'warning';
        return 'neutral';
    };

    return (
        <AppLayout
            title="Tukar Shift"
            subtitle="Pengajuan tukar shift antar-karyawan wajib mendapatkan persetujuan Supervisor/HR."
            actions={
                myUpcomingRosters.length > 0 ? (
                    <Button size="sm" onClick={() => setOpen(true)}>
                        <Plus className="h-4 w-4" />
                        Ajukan Tukar Shift
                    </Button>
                ) : undefined
            }
        >
            <Card>
                {swaps.data.length === 0 ? (
                    <EmptyState icon={ArrowLeftRight} title="Belum ada pengajuan tukar shift" description="Pengajuan tukar jadwal antar-rekan kerja akan tampil di sini." />
                ) : (
                    <div className="overflow-x-auto">
                        <table className="min-w-full divide-y divide-slate-100 text-[13px]">
                            <thead className="bg-slate-50/70 text-left text-[11.5px] font-semibold tracking-wider text-slate-500 uppercase">
                                <tr>
                                    <th className="px-5 py-3">Pemohon</th>
                                    <th className="px-5 py-3">Ditukar Dengan</th>
                                    <th className="px-5 py-3">Alasan</th>
                                    <th className="px-5 py-3">Status</th>
                                    {canApprove && <th className="px-5 py-3 text-right">Aksi</th>}
                                </tr>
                            </thead>
                            <tbody className="divide-y divide-slate-100 bg-white">
                                {swaps.data.map((sw) => (
                                    <tr key={sw.id}>
                                        <td className="px-5 py-3.5">
                                            <p className="font-semibold text-slate-900">{sw.requester.full_name}</p>
                                            <p className="text-[12px] text-slate-500">
                                                {formatDateId(sw.requester_roster.work_date)} · {sw.requester_roster.shift?.code ?? 'Libur'}
                                            </p>
                                        </td>
                                        <td className="px-5 py-3.5">
                                            <p className="font-semibold text-slate-900">{sw.target.full_name}</p>
                                            <p className="text-[12px] text-slate-500">
                                                {formatDateId(sw.target_roster.work_date)} · {sw.target_roster.shift?.code ?? 'Libur'}
                                            </p>
                                        </td>
                                        <td className="max-w-xs px-5 py-3.5 text-slate-600">
                                            <p>{sw.reason}</p>
                                            {sw.review_notes && (
                                                <p className="mt-1 text-[11.5px] text-slate-400 italic">Catatan: {sw.review_notes}</p>
                                            )}
                                        </td>
                                        <td className="px-5 py-3.5 whitespace-nowrap">
                                            <Badge tone={tone(sw.status)}>{sw.status}</Badge>
                                        </td>
                                        {canApprove && (
                                            <td className="px-5 py-3.5 text-right whitespace-nowrap">
                                                {sw.status === 'menunggu' ? (
                                                    <div className="inline-flex gap-1.5">
                                                        <Button size="sm" onClick={() => review(sw.id, 'disetujui')}>Setujui</Button>
                                                        <Button size="sm" variant="danger" onClick={() => review(sw.id, 'ditolak')}>Tolak</Button>
                                                    </div>
                                                ) : (
                                                    <span className="text-[12px] text-slate-400">{sw.reviewer?.name ?? '—'}</span>
                                                )}
                                            </td>
                                        )}
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                )}
                <Pagination links={swaps.links} from={swaps.from} to={swaps.to} total={swaps.total} />
            </Card>

            <Modal open={open} onClose={() => setOpen(false)} title="Ajukan Tukar Shift">
                <form onSubmit={submit} className="space-y-4">
                    <Field label="Jadwal Saya" error={form.errors.requester_roster_id} required>
                        <select value={form.data.requester_roster_id} onChange={(e) => form.setData('requester_roster_id', e.target.value)} className={inputClass}>
                            <option value="">— Pilih Jadwal Anda —</option>
                            {myUpcomingRosters.map((r) => (
                                <option key={r.id} value={r.id}>
                                    {formatDateId(r.work_date)} — {r.shift?.name ?? 'Libur'}
                                </option>
                            ))}
                        </select>
                    </Field>
                    <Field label="Jadwal Rekan Kerja" error={form.errors.target_roster_id} required>
                        <select value={form.data.target_roster_id} onChange={(e) => form.setData('target_roster_id', e.target.value)} className={inputClass}>
                            <option value="">— Pilih Jadwal Rekan —</option>
                            {colleagueRosters.map((r) => (
                                <option key={r.id} value={r.id}>
                                    {r.employee?.full_name} · {formatDateId(r.work_date)} ({r.shift?.code ?? 'Libur'})
                                </option>
                            ))}
                        </select>
                    </Field>
                    <Field label="Alasan Tukar Shift" error={form.errors.reason} required>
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
