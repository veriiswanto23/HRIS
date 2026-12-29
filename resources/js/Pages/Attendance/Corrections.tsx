import React, { useState } from 'react';
import { router, useForm } from '@inertiajs/react';
import { Paperclip, Plus, Wrench } from 'lucide-react';
import AppLayout from '@/Layouts/AppLayout';
import { Badge, Button, Card, EmptyState, Field, Modal, Pagination, inputClass } from '@/Components/UI';
import { formatDateId } from '@/lib/format';
import type { Paginated } from '@/types';
import { promptText } from '@/lib/swal';

interface CorrectionItem {
    id: number;
    employee_id: number;
    employee_number: string | null;
    employee_name: string | null;
    work_date: string;
    type: 'clock_in' | 'clock_out' | 'ubah_status';
    requested_time: string | null;
    requested_status: string | null;
    reason: string;
    has_attachment: boolean;
    attachment_url: string | null;
    status: 'menunggu' | 'disetujui' | 'ditolak';
    reviewer_name: string | null;
    reviewed_at: string | null;
    review_notes: string | null;
}

export default function CorrectionsPage({
    corrections,
    canSubmit,
    canReview,
}: {
    corrections: Paginated<CorrectionItem>;
    canSubmit: boolean;
    canReview: boolean;
}) {
    const [open, setOpen] = useState(false);

    const form = useForm<{
        work_date: string;
        type: 'clock_in' | 'clock_out' | 'ubah_status';
        requested_clock_time: string;
        requested_status: string;
        reason: string;
        attachment: File | null;
    }>({
        work_date: new Date().toISOString().slice(0, 10),
        type: 'clock_out',
        requested_clock_time: '17:00',
        requested_status: 'hadir',
        reason: '',
        attachment: null,
    });

    const submit = (e: React.FormEvent) => {
        e.preventDefault();
        form.post(route('corrections.store'), {
            forceFormData: true,
            onSuccess: () => {
                setOpen(false);
                form.reset('reason', 'attachment');
            },
        });
    };

    const review = async (id: number, decision: 'disetujui' | 'ditolak') => {
        const notes = await promptText({
            title: decision === 'disetujui' ? 'Setujui Koreksi Absensi?' : 'Tolak Koreksi Absensi?',
            inputPlaceholder: 'Catatan tinjauan (opsional)...',
            confirmText: decision === 'disetujui' ? 'Ya, Setujui' : 'Ya, Tolak',
            tone: decision === 'disetujui' ? 'primary' : 'danger',
        });
        if (notes === null) return;
        router.post(route('corrections.review', id), { decision, review_notes: notes });
    };

    const tone = (st: string): 'warning' | 'success' | 'danger' => {
        if (st === 'disetujui') return 'success';
        if (st === 'ditolak') return 'danger';
        return 'warning';
    };

    return (
        <AppLayout
            title="Koreksi Absensi"
            subtitle="Data absensi asli tidak pernah ditimpa — koreksi yang disetujui tercatat sebagai penyesuaian teraudit."
            actions={
                canSubmit ? (
                    <Button size="sm" onClick={() => setOpen(true)}>
                        <Plus className="h-4 w-4" />
                        Ajukan Koreksi
                    </Button>
                ) : undefined
            }
        >
            <Card>
                {corrections.data.length === 0 ? (
                    <EmptyState icon={Wrench} title="Belum ada pengajuan koreksi" description="Koreksi absen masuk/pulang atau status harian akan tampil di sini." />
                ) : (
                    <div className="overflow-x-auto">
                        <table className="min-w-full divide-y divide-slate-100 text-[13px]">
                            <thead className="bg-slate-50/70 text-left text-[11.5px] font-semibold tracking-wider text-slate-500 uppercase">
                                <tr>
                                    <th className="px-5 py-3">Karyawan</th>
                                    <th className="px-5 py-3">Tanggal &amp; Jenis</th>
                                    <th className="px-5 py-3">Usulan</th>
                                    <th className="px-5 py-3">Alasan &amp; Bukti</th>
                                    <th className="px-5 py-3">Status</th>
                                    {canReview && <th className="px-5 py-3 text-right">Aksi</th>}
                                </tr>
                            </thead>
                            <tbody className="divide-y divide-slate-100 bg-white">
                                {corrections.data.map((c) => (
                                    <tr key={c.id}>
                                        <td className="px-5 py-3.5">
                                            <p className="font-semibold text-slate-900">{c.employee_name}</p>
                                            <p className="font-mono text-[11.5px] text-slate-500">{c.employee_number}</p>
                                        </td>
                                        <td className="px-5 py-3.5 whitespace-nowrap">
                                            <p className="font-medium text-slate-800">{formatDateId(c.work_date)}</p>
                                            <p className="text-[11.5px] text-slate-500">{c.type.replace(/_/g, ' ')}</p>
                                        </td>
                                        <td className="px-5 py-3.5 whitespace-nowrap font-mono text-[12px] text-slate-800">
                                            {c.type === 'ubah_status' ? c.requested_status : (c.requested_time ?? '—')}
                                        </td>
                                        <td className="max-w-xs px-5 py-3.5 text-slate-600">
                                            <p>{c.reason}</p>
                                            {c.has_attachment && c.attachment_url && (
                                                <a
                                                    href={c.attachment_url}
                                                    target="_blank"
                                                    rel="noreferrer"
                                                    className="mt-1 inline-flex items-center gap-1 text-[12px] font-medium text-[#0f766e] hover:underline"
                                                >
                                                    <Paperclip className="h-3 w-3" />
                                                    Lihat Lampiran
                                                </a>
                                            )}
                                            {c.review_notes && (
                                                <p className="mt-1 text-[11.5px] text-slate-400 italic">Catatan: {c.review_notes}</p>
                                            )}
                                        </td>
                                        <td className="px-5 py-3.5 whitespace-nowrap">
                                            <Badge tone={tone(c.status)}>{c.status}</Badge>
                                        </td>
                                        {canReview && (
                                            <td className="px-5 py-3.5 text-right whitespace-nowrap">
                                                {c.status === 'menunggu' ? (
                                                    <div className="inline-flex gap-1.5">
                                                        <Button size="sm" onClick={() => review(c.id, 'disetujui')}>Setujui</Button>
                                                        <Button size="sm" variant="danger" onClick={() => review(c.id, 'ditolak')}>Tolak</Button>
                                                    </div>
                                                ) : (
                                                    <span className="text-[12px] text-slate-400">{c.reviewer_name ?? '—'}</span>
                                                )}
                                            </td>
                                        )}
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                )}
                <Pagination links={corrections.links} from={corrections.from} to={corrections.to} total={corrections.total} />
            </Card>

            <Modal open={open} onClose={() => setOpen(false)} title="Ajukan Koreksi Absensi">
                <form onSubmit={submit} className="space-y-4">
                    <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
                        <Field label="Tanggal Kerja" error={form.errors.work_date} required>
                            <input type="date" value={form.data.work_date} onChange={(e) => form.setData('work_date', e.target.value)} className={inputClass} />
                        </Field>
                        <Field label="Jenis Koreksi" error={form.errors.type} required>
                            <select value={form.data.type} onChange={(e) => form.setData('type', e.target.value as 'clock_in' | 'clock_out' | 'ubah_status')} className={inputClass}>
                                <option value="clock_in">Absen Masuk</option>
                                <option value="clock_out">Absen Pulang</option>
                                <option value="ubah_status">Ubah Status Harian</option>
                            </select>
                        </Field>
                    </div>
                    {form.data.type === 'ubah_status' ? (
                        <Field label="Usulan Status" error={form.errors.requested_status} required>
                            <select value={form.data.requested_status} onChange={(e) => form.setData('requested_status', e.target.value)} className={inputClass}>
                                <option value="hadir">Hadir</option>
                                <option value="terlambat">Terlambat</option>
                                <option value="libur">Libur</option>
                            </select>
                        </Field>
                    ) : (
                        <Field label="Jam Seharusnya (WIB)" error={form.errors.requested_clock_time} required>
                            <input type="time" value={form.data.requested_clock_time} onChange={(e) => form.setData('requested_clock_time', e.target.value)} className={inputClass} />
                        </Field>
                    )}
                    <Field label="Alasan Koreksi" error={form.errors.reason} required>
                        <textarea rows={3} value={form.data.reason} onChange={(e) => form.setData('reason', e.target.value)} className={inputClass} />
                    </Field>
                    <Field label="Lampiran Bukti (Opsional)" error={form.errors.attachment} hint="JPG/PNG/PDF maks. 4 MB, disimpan privat.">
                        <input
                            type="file"
                            accept="image/*,.pdf"
                            onChange={(e) => form.setData('attachment', e.target.files?.[0] ?? null)}
                            className="block w-full text-[13px] text-slate-600 file:mr-3 file:rounded-lg file:border-0 file:bg-slate-100 file:px-3 file:py-2 file:text-[12.5px] file:font-medium file:text-slate-700 hover:file:bg-slate-200"
                        />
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
