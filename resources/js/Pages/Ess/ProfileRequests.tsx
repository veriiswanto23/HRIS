import { useState } from 'react';
import { router, useForm } from '@inertiajs/react';
import { CheckCircle2, Plus, UserCheck, XCircle } from 'lucide-react';
import AppLayout from '@/Layouts/AppLayout';
import {
    Badge,
    Button,
    Card,
    CardHeader,
    EmptyState,
    Field,
    Modal,
    Pagination,
    inputClass,
} from '@/Components/UI';
import { formatDateId } from '@/lib/format';
import type { Paginated } from '@/types';
import { confirmAction, promptText } from '@/lib/swal';

interface ChangeRequestRow {
    id: number;
    requested_changes: Record<string, string>;
    old_values: Record<string, string | null>;
    reason: string;
    status: 'menunggu' | 'disetujui' | 'ditolak';
    review_notes?: string | null;
    created_at: string;
    employee?: { id: number; employee_number: string; full_name: string };
    reviewer?: { id: number; name: string } | null;
}

export default function ProfileRequests({
    requests,
    canSubmit,
    canApprove,
}: {
    requests: Paginated<ChangeRequestRow>;
    canSubmit: boolean;
    canApprove: boolean;
}) {
    const [open, setOpen] = useState(false);
    const form = useForm({
        phone: '',
        address: '',
        reason: '',
    });

    const decide = async (id: number, decision: 'disetujui' | 'ditolak') => {
        if (decision === 'ditolak') {
            const review_notes = await promptText({
                title: 'Tolak Koreksi Data Pribadi?',
                inputPlaceholder: 'Alasan penolakan (opsional)...',
                confirmText: 'Ya, Tolak',
                tone: 'danger',
            });
            if (review_notes === null) return;
            router.post(route('ess.profile-requests.review', id), { decision, review_notes });
            return;
        }
        const ok = await confirmAction({
            title: 'Setujui Koreksi Data Pribadi?',
            text: 'Perubahan data profil karyawan akan langsung diterapkan.',
            confirmText: 'Ya, Setujui',
            tone: 'primary',
        });
        if (!ok) return;
        router.post(route('ess.profile-requests.review', id), { decision, review_notes: '' });
    };

    const statusTone = (status: string) =>
        status === 'disetujui' ? 'success' : status === 'ditolak' ? 'danger' : 'warning';

    return (
        <AppLayout
            title="Koreksi Data Pribadi"
            subtitle="Ajukan perubahan nomor HP atau alamat; perubahan hanya berlaku setelah disetujui HR."
            actions={
                canSubmit ? (
                    <Button size="sm" onClick={() => setOpen(true)}>
                        <Plus className="h-4 w-4" />
                        <span>Ajukan Koreksi</span>
                    </Button>
                ) : undefined
            }
        >
            <Card>
                <CardHeader
                    title="Riwayat Pengajuan Koreksi"
                    description="Seluruh perubahan yang disetujui tercatat otomatis dalam audit log."
                />
                {requests.data.length === 0 ? (
                    <EmptyState
                        icon={UserCheck}
                        title="Belum ada pengajuan koreksi"
                        description="Gunakan tombol Ajukan Koreksi bila nomor HP atau alamat Anda berubah."
                    />
                ) : (
                    <>
                        <div className="overflow-x-auto">
                            <table className="w-full min-w-[780px] text-left text-[13px]">
                                <thead className="border-b border-slate-100 bg-slate-50/70 text-[11.5px] font-semibold tracking-wide text-slate-500 uppercase">
                                    <tr>
                                        <th className="px-5 py-3">Karyawan</th>
                                        <th className="px-4 py-3">Perubahan Diajukan</th>
                                        <th className="px-4 py-3">Alasan</th>
                                        <th className="px-4 py-3">Status</th>
                                        <th className="px-4 py-3">Tanggal</th>
                                        {canApprove && <th className="px-5 py-3 text-right">Aksi HR</th>}
                                    </tr>
                                </thead>
                                <tbody className="divide-y divide-slate-100">
                                    {requests.data.map((req) => (
                                        <tr key={req.id} className="align-top hover:bg-slate-50/60">
                                            <td className="px-5 py-3">
                                                <div className="font-medium text-slate-900">
                                                    {req.employee?.full_name}
                                                </div>
                                                <div className="font-mono text-[11px] text-slate-500">
                                                    {req.employee?.employee_number}
                                                </div>
                                            </td>
                                            <td className="px-4 py-3 space-y-1 text-[12.5px]">
                                                {req.requested_changes.phone && (
                                                    <div>
                                                        <span className="font-medium text-slate-600">No. HP:</span>{' '}
                                                        <span className="line-through text-slate-400">
                                                            {req.old_values?.phone || '—'}
                                                        </span>{' '}
                                                        →{' '}
                                                        <span className="font-semibold text-slate-900">
                                                            {req.requested_changes.phone}
                                                        </span>
                                                    </div>
                                                )}
                                                {req.requested_changes.address && (
                                                    <div>
                                                        <span className="font-medium text-slate-600">Alamat:</span>{' '}
                                                        <span className="line-through text-slate-400">
                                                            {req.old_values?.address || '—'}
                                                        </span>{' '}
                                                        →{' '}
                                                        <span className="font-semibold text-slate-900">
                                                            {req.requested_changes.address}
                                                        </span>
                                                    </div>
                                                )}
                                            </td>
                                            <td className="px-4 py-3 text-slate-600">
                                                <div>{req.reason}</div>
                                                {req.review_notes && (
                                                    <div className="mt-1 text-[11.5px] text-slate-400">
                                                        Catatan HR: {req.review_notes}
                                                    </div>
                                                )}
                                            </td>
                                            <td className="px-4 py-3">
                                                <Badge tone={statusTone(req.status)}>
                                                    {req.status === 'disetujui'
                                                        ? 'Disetujui'
                                                        : req.status === 'ditolak'
                                                          ? 'Ditolak'
                                                          : 'Menunggu'}
                                                </Badge>
                                            </td>
                                            <td className="px-4 py-3 text-[12.5px] text-slate-500">
                                                {formatDateId(req.created_at)}
                                            </td>
                                            {canApprove && (
                                                <td className="px-5 py-3 text-right">
                                                    {req.status === 'menunggu' ? (
                                                        <div className="inline-flex gap-1.5">
                                                            <Button
                                                                size="sm"
                                                                variant="secondary"
                                                                onClick={() => decide(req.id, 'disetujui')}
                                                            >
                                                                <CheckCircle2 className="h-3.5 w-3.5 text-emerald-600" />
                                                                Setujui
                                                            </Button>
                                                            <Button
                                                                size="sm"
                                                                variant="ghost"
                                                                onClick={() => decide(req.id, 'ditolak')}
                                                            >
                                                                <XCircle className="h-3.5 w-3.5 text-rose-600" />
                                                                Tolak
                                                            </Button>
                                                        </div>
                                                    ) : (
                                                        <span className="text-[11.5px] text-slate-400">
                                                            {req.reviewer?.name || 'Selesai'}
                                                        </span>
                                                    )}
                                                </td>
                                            )}
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                        <Pagination
                            links={requests.links}
                            from={requests.from}
                            to={requests.to}
                            total={requests.total}
                        />
                    </>
                )}
            </Card>

            <Modal
                open={open}
                onClose={() => setOpen(false)}
                title="Ajukan Koreksi Data Pribadi"
                description="Isi minimal satu kolom yang ingin diubah. Untuk perubahan sensitif (KTP/rekening), hubungi HR langsung."
            >
                <form
                    onSubmit={(e) => {
                        e.preventDefault();
                        form.post(route('ess.profile-requests.store'), {
                            onSuccess: () => {
                                form.reset();
                                setOpen(false);
                            },
                        });
                    }}
                    className="space-y-4"
                >
                    <Field label="Nomor HP Baru" error={form.errors.phone}>
                        <input
                            type="text"
                            className={inputClass}
                            value={form.data.phone}
                            onChange={(e) => form.setData('phone', e.target.value)}
                            placeholder="Mis. 081298765432"
                        />
                    </Field>
                    <Field label="Alamat Domisili Baru" error={form.errors.address}>
                        <textarea
                            rows={2}
                            className={inputClass}
                            value={form.data.address}
                            onChange={(e) => form.setData('address', e.target.value)}
                            placeholder="Kosongkan jika tidak berubah"
                        />
                    </Field>
                    <Field label="Alasan Perubahan" error={form.errors.reason} required>
                        <textarea
                            rows={2}
                            className={inputClass}
                            value={form.data.reason}
                            onChange={(e) => form.setData('reason', e.target.value)}
                            required
                        />
                    </Field>
                    <div className="flex justify-end gap-2 pt-2">
                        <Button variant="secondary" onClick={() => setOpen(false)}>
                            Batal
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
