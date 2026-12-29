import AppLayout from '@/Layouts/AppLayout';
import { Badge, Card } from '@/Components/UI';

interface LeaveTypeItem {
    id: number;
    code: string;
    name: string;
    attendance_status: string;
    annual_quota: number;
    min_tenure_months: number;
    deducts_balance: boolean;
    requires_attachment: boolean;
    attachment_required_after_days: number;
    min_notice_days: number;
    allow_retroactive: boolean;
    max_retroactive_days: number;
    max_carry_over_days: number | null;
    carry_over_expiry_month: number | null;
    is_active: boolean;
}

export default function LeaveTypesPage({ leaveTypes }: { leaveTypes: LeaveTypeItem[] }) {
    return (
        <AppLayout
            title="Master Jenis Cuti &amp; Izin"
            subtitle="Konfigurasi kuota, masa kerja minimum, batas pengajuan, carry-over, dan kewajiban surat dokter."
        >
            <Card>
                <div className="overflow-x-auto">
                    <table className="min-w-full divide-y divide-slate-100 text-[13px]">
                        <thead className="bg-slate-50/70 text-left text-[11.5px] font-semibold tracking-wider text-slate-500 uppercase">
                            <tr>
                                <th className="px-5 py-3">Jenis</th>
                                <th className="px-5 py-3 text-center">Kuota / Masa Kerja</th>
                                <th className="px-5 py-3">Aturan Pengajuan</th>
                                <th className="px-5 py-3">Lampiran</th>
                                <th className="px-5 py-3">Carry-Over</th>
                                <th className="px-5 py-3">Status</th>
                            </tr>
                        </thead>
                        <tbody className="divide-y divide-slate-100 bg-white">
                            {leaveTypes.map((lt) => (
                                <tr key={lt.id}>
                                    <td className="px-5 py-3.5">
                                        <p className="font-semibold text-slate-900">{lt.name}</p>
                                        <p className="font-mono text-[11.5px] text-slate-500">{lt.code} · {lt.attendance_status}</p>
                                    </td>
                                    <td className="px-5 py-3.5 text-center tabular-nums">
                                        {lt.deducts_balance ? (
                                            <>
                                                <p className="font-semibold text-slate-900">{lt.annual_quota} hari</p>
                                                <p className="text-[11.5px] text-slate-500">Min. {lt.min_tenure_months} bln</p>
                                            </>
                                        ) : (
                                            <span className="text-slate-500">Tidak potong saldo</span>
                                        )}
                                    </td>
                                    <td className="px-5 py-3.5 text-slate-600">
                                        {lt.allow_retroactive
                                            ? `Retroaktif maks. H+${lt.max_retroactive_days}`
                                            : `Min. H-${lt.min_notice_days}`}
                                    </td>
                                    <td className="px-5 py-3.5 text-slate-600">
                                        {lt.requires_attachment
                                            ? `Wajib mulai hari ke-${lt.attachment_required_after_days + 1}`
                                            : 'Opsional'}
                                    </td>
                                    <td className="px-5 py-3.5 text-slate-600">
                                        {lt.carry_over_expiry_month
                                            ? `${lt.max_carry_over_days === null ? 'Tanpa batas' : lt.max_carry_over_days + ' hr'} (hangus bln ${lt.carry_over_expiry_month})`
                                            : '—'}
                                    </td>
                                    <td className="px-5 py-3.5">
                                        <Badge tone={lt.is_active ? 'success' : 'neutral'}>{lt.is_active ? 'Aktif' : 'Nonaktif'}</Badge>
                                    </td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </div>
            </Card>
        </AppLayout>
    );
}
