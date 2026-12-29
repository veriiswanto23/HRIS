import React, { useState } from 'react';
import { router, useForm } from '@inertiajs/react';
import { CalendarOff, Paperclip, Plus, Send } from 'lucide-react';
import AppLayout from '@/Layouts/AppLayout';
import { Badge, Button, Card, CardHeader, EmptyState, Field, Modal, Pagination, inputClass } from '@/Components/UI';
import { formatDateId } from '@/lib/format';
import type { Paginated } from '@/types';
import { promptText } from '@/lib/swal';

interface BalanceItem {
    id: number;
    leave_type_name: string;
    year: number;
    entitlement_days: number;
    carry_over_days: number;
    carried_expires_at: string | null;
    used_days: number;
    available_days: number;
    logs: Array<{ id: number; change_type: string; amount: number; balance_after: number; notes: string | null; created_at: string }>;
}

interface LeaveReqItem {
    id: number;
    employee_number: string | null;
    employee_name: string | null;
    leave_type_name: string | null;
    attendance_status: string | null;
    start_date: string;
    end_date: string;
    total_days: number;
    reason: string;
    has_attachment: boolean;
    attachment_url: string | null;
    status: string;
    current_step: string;
    cancellation_reason: string | null;
    can_approve_now: boolean;
    is_owner: boolean;
    logs: Array<{ step: string; decision: string; approver_name: string | null; notes: string | null; created_at: string }>;
}

interface LeaveTypeOpt {
    id: number;
    code: string;
    name: string;
    min_notice_days: number;
    allow_retroactive: boolean;
    max_retroactive_days: number;
    requires_attachment: boolean;
    attachment_required_after_days: number;
}

export default function LeaveIndex({
    requests,
    myBalances,
    leaveTypes,
    canSubmit,
    filters,
}: {
    requests: Paginated<LeaveReqItem>;
    myBalances: BalanceItem[];
    leaveTypes: LeaveTypeOpt[];
    canSubmit: boolean;
    filters: { status: string };
}) {
    const [open, setOpen] = useState(false);
    const [statusFilter, setStatusFilter] = useState(filters.status);
    const form = useForm<{
        leave_type_id: string;
        start_date: string;
        end_date: string;
        reason: string;
        as_draft: boolean;
        attachment: File | null;
    }>({
        leave_type_id: leaveTypes[0] ? String(leaveTypes[0].id) : '',
        start_date: '',
        end_date: '',
        reason: '',
        as_draft: false,
        attachment: null,
    });

    const selectedType = leaveTypes.find((lt) => String(lt.id) === form.data.leave_type_id);

    const submit = (e: React.FormEvent, asDraft = false) => {
        e.preventDefault();
        form.transform((data) => ({ ...data, as_draft: asDraft }));
        form.post(route('leaves.store'), {
            forceFormData: true,
            onSuccess: () => {
                setOpen(false);
                form.reset('start_date', 'end_date', 'reason', 'attachment');
            },
        });
    };

    const decide = async (id: number, decision: 'disetujui' | 'ditolak') => {
        const notes = await promptText({
            title: decision === 'disetujui' ? 'Setujui Pengajuan Cuti / Izin?' : 'Tolak Pengajuan Cuti / Izin?',
            inputPlaceholder: 'Catatan keputusan (opsional)...',
            confirmText: decision === 'disetujui' ? 'Ya, Setujui' : 'Ya, Tolak',
            tone: decision === 'disetujui' ? 'primary' : 'danger',
        });
        if (notes === null) return;
        router.post(route('leaves.decide', id), { decision, notes });
    };

    const cancelReq = async (id: number) => {
        const reason = await promptText({
            title: 'Ajukan Pembatalan Cuti / Izin?',
            text: 'Tuliskan alasan pembatalan (minimal 5 karakter).',
            inputPlaceholder: 'Alasan pembatalan...',
            confirmText: 'Ajukan Pembatalan',
            required: true,
            minLength: 5,
            tone: 'danger',
        });
        if (!reason) return;
        router.post(route('leaves.cancel', id), { cancellation_reason: reason });
    };

    const statusTone = (st: string): 'success' | 'warning' | 'danger' | 'info' | 'neutral' => {
        if (st === 'disetujui') return 'success';
        if (st === 'ditolak') return 'danger';
        if (st === 'dibatalkan' || st === 'draft') return 'neutral';
        if (st === 'menunggu_hr' || st === 'menunggu_pembatalan') return 'info';
        return 'warning';
    };

    return (
        <AppLayout
            title="Cuti, Izin &amp; Sakit"
            subtitle="Pengajuan dengan validasi saldo, aturan H-3 / surat dokter, dan approval berjenjang Supervisor → HR."
            actions={
                canSubmit ? (
                    <Button size="sm" onClick={() => setOpen(true)}>
                        <Plus className="h-4 w-4" />
                        Ajukan Cuti / Izin
                    </Button>
                ) : undefined
            }
        >
            {/* Saldo Cuti Saya */}
            {myBalances.length > 0 && (
                <div className="mb-6 grid grid-cols-1 gap-4 md:grid-cols-2">
                    {myBalances.map((bal) => (
                        <Card key={bal.id}>
                            <CardHeader
                                title={`${bal.leave_type_name} (${bal.year})`}
                                description={
                                    bal.carry_over_days > 0 && bal.carried_expires_at
                                        ? new Date(bal.carried_expires_at + 'T23:59:59+07:00') < new Date()
                                            ? `Carry-over ${bal.carry_over_days} hari telah hangus pada ${formatDateId(bal.carried_expires_at)}.`
                                            : `Termasuk carry-over ${bal.carry_over_days} hari (hangus ${formatDateId(bal.carried_expires_at)}).`
                                        : 'Cuti penuh 12 hari diberikan setelah masa kerja 12 bulan.'
                                }
                                action={
                                    <span className="text-2xl font-bold text-[#0f766e] tabular-nums">
                                        {bal.available_days} <span className="text-[13px] font-medium text-slate-500">hari</span>
                                    </span>
                                }
                            />
                            <div className="grid grid-cols-3 gap-3 px-5 py-3.5 text-center text-[12.5px] tabular-nums">
                                <div>
                                    <p className="text-slate-500">Hak Tahun Ini</p>
                                    <p className="font-semibold text-slate-900">{bal.entitlement_days} hari</p>
                                </div>
                                <div>
                                    <p className="text-slate-500">Carry-Over</p>
                                    <p className="font-semibold text-slate-900">{bal.carry_over_days} hari</p>
                                </div>
                                <div>
                                    <p className="text-slate-500">Terpakai</p>
                                    <p className="font-semibold text-rose-700">{bal.used_days} hari</p>
                                </div>
                            </div>
                        </Card>
                    ))}
                </div>
            )}

            <Card>
                <div className="flex flex-wrap items-center gap-2 border-b border-slate-100 p-4">
                    <select
                        value={statusFilter}
                        onChange={(e) => {
                            setStatusFilter(e.target.value);
                            router.get(route('leaves.index'), { status: e.target.value || undefined }, { preserveState: true, replace: true });
                        }}
                        className={`${inputClass} sm:w-56`}
                    >
                        <option value="">Semua Status</option>
                        <option value="draft">Draft</option>
                        <option value="diajukan">Menunggu Supervisor</option>
                        <option value="menunggu_hr">Menunggu HR</option>
                        <option value="disetujui">Disetujui</option>
                        <option value="menunggu_pembatalan">Menunggu Pembatalan</option>
                        <option value="ditolak">Ditolak</option>
                        <option value="dibatalkan">Dibatalkan</option>
                    </select>
                </div>

                {requests.data.length === 0 ? (
                    <EmptyState icon={CalendarOff} title="Belum ada pengajuan" description="Pengajuan cuti, izin, atau sakit akan tampil di sini." />
                ) : (
                    <div className="overflow-x-auto">
                        <table className="min-w-full divide-y divide-slate-100 text-[13px]">
                            <thead className="bg-slate-50/70 text-left text-[11.5px] font-semibold tracking-wider text-slate-500 uppercase">
                                <tr>
                                    <th className="px-5 py-3">Karyawan</th>
                                    <th className="px-5 py-3">Jenis &amp; Tanggal</th>
                                    <th className="px-5 py-3 text-center">Hari</th>
                                    <th className="px-5 py-3">Alasan &amp; Bukti</th>
                                    <th className="px-5 py-3">Status &amp; Tahap</th>
                                    <th className="px-5 py-3 text-right">Aksi</th>
                                </tr>
                            </thead>
                            <tbody className="divide-y divide-slate-100 bg-white">
                                {requests.data.map((r) => (
                                    <tr key={r.id}>
                                        <td className="px-5 py-3.5">
                                            <p className="font-semibold text-slate-900">{r.employee_name}</p>
                                            <p className="font-mono text-[11.5px] text-slate-500">{r.employee_number}</p>
                                        </td>
                                        <td className="px-5 py-3.5 whitespace-nowrap">
                                            <p className="font-medium text-slate-800">{r.leave_type_name}</p>
                                            <p className="text-[12px] text-slate-500 tabular-nums">
                                                {formatDateId(r.start_date)} – {formatDateId(r.end_date)}
                                            </p>
                                        </td>
                                        <td className="px-5 py-3.5 text-center font-semibold tabular-nums">{r.total_days}</td>
                                        <td className="max-w-xs px-5 py-3.5 text-slate-600">
                                            <p>{r.reason}</p>
                                            {r.has_attachment && r.attachment_url && (
                                                <a href={r.attachment_url} target="_blank" rel="noreferrer" className="mt-1 inline-flex items-center gap-1 text-[12px] font-medium text-[#0f766e] hover:underline">
                                                    <Paperclip className="h-3 w-3" />
                                                    Lampiran
                                                </a>
                                            )}
                                            {r.cancellation_reason && (
                                                <p className="mt-1 text-[11.5px] text-amber-700">Alasan batal: {r.cancellation_reason}</p>
                                            )}
                                        </td>
                                        <td className="px-5 py-3.5 whitespace-nowrap">
                                            <Badge tone={statusTone(r.status)}>{r.status.replace(/_/g, ' ')}</Badge>
                                            {r.current_step !== 'selesai' && (
                                                <p className="mt-1 text-[11px] text-slate-400">Tahap: {r.current_step}</p>
                                            )}
                                        </td>
                                        <td className="px-5 py-3.5 text-right whitespace-nowrap">
                                            <div className="inline-flex gap-1.5">
                                                {r.can_approve_now && (
                                                    <>
                                                        <Button size="sm" onClick={() => decide(r.id, 'disetujui')}>Setujui</Button>
                                                        <Button size="sm" variant="danger" onClick={() => decide(r.id, 'ditolak')}>Tolak</Button>
                                                    </>
                                                )}
                                                {r.is_owner && r.status === 'draft' && (
                                                    <Button size="sm" onClick={() => router.post(route('leaves.submit', r.id))}>
                                                        <Send className="h-3.5 w-3.5" />
                                                        Ajukan
                                                    </Button>
                                                )}
                                                {r.is_owner && r.status === 'disetujui' && (
                                                    <Button size="sm" variant="secondary" onClick={() => cancelReq(r.id)}>
                                                        Ajukan Batal
                                                    </Button>
                                                )}
                                            </div>
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                )}
                <Pagination links={requests.links} from={requests.from} to={requests.to} total={requests.total} />
            </Card>

            <Modal open={open} onClose={() => setOpen(false)} title="Ajukan Cuti, Izin, atau Sakit" maxWidth="lg">
                <form onSubmit={(e) => submit(e, false)} className="space-y-4">
                    <Field label="Jenis Pengajuan" error={form.errors.leave_type_id} required>
                        <select value={form.data.leave_type_id} onChange={(e) => form.setData('leave_type_id', e.target.value)} className={inputClass}>
                            {leaveTypes.map((lt) => (
                                <option key={lt.id} value={lt.id}>{lt.name}</option>
                            ))}
                        </select>
                        {selectedType && (
                            <p className="mt-1 text-[12px] text-slate-500">
                                {selectedType.allow_retroactive
                                    ? `Boleh retroaktif maks. H+${selectedType.max_retroactive_days}.`
                                    : `Wajib diajukan minimal H-${selectedType.min_notice_days}.`}{' '}
                                {selectedType.requires_attachment &&
                                    `Wajib lampiran/surat dokter mulai hari ke-${selectedType.attachment_required_after_days + 1}.`}
                            </p>
                        )}
                    </Field>
                    <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
                        <Field label="Tanggal Mulai" error={form.errors.start_date} required>
                            <input type="date" value={form.data.start_date} onChange={(e) => form.setData('start_date', e.target.value)} className={inputClass} />
                        </Field>
                        <Field label="Tanggal Selesai" error={form.errors.end_date} required>
                            <input type="date" value={form.data.end_date} onChange={(e) => form.setData('end_date', e.target.value)} className={inputClass} />
                        </Field>
                    </div>
                    <Field label="Alasan" error={form.errors.reason} required>
                        <textarea rows={3} value={form.data.reason} onChange={(e) => form.setData('reason', e.target.value)} className={inputClass} />
                    </Field>
                    <Field label="Lampiran (Surat Dokter / Bukti)" error={form.errors.attachment} hint="JPG/PNG/PDF maks. 4 MB, disimpan privat.">
                        <input
                            type="file"
                            accept="image/*,.pdf"
                            onChange={(e) => form.setData('attachment', e.target.files?.[0] ?? null)}
                            className="block w-full text-[13px] text-slate-600 file:mr-3 file:rounded-lg file:border-0 file:bg-slate-100 file:px-3 file:py-2 file:text-[12.5px] file:font-medium"
                        />
                    </Field>
                    {(form.errors as Record<string, string>).total_days && (
                        <p className="text-[12.5px] font-medium text-rose-600">{(form.errors as Record<string, string>).total_days}</p>
                    )}
                    <div className="flex justify-end gap-2 pt-2">
                        <Button variant="secondary" type="button" disabled={form.processing} onClick={(e) => submit(e, true)}>
                            Simpan Draft
                        </Button>
                        <Button type="submit" disabled={form.processing}>
                            Kirim Pengajuan
                        </Button>
                    </div>
                </form>
            </Modal>
        </AppLayout>
    );
}
