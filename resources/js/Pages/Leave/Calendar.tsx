import { CalendarDays } from 'lucide-react';
import AppLayout from '@/Layouts/AppLayout';
import { Badge, Card, EmptyState } from '@/Components/UI';
import { formatDateId } from '@/lib/format';

interface TeamEvent {
    id: number;
    employee_name: string | null;
    site_name: string;
    category_label: string;
    start_date: string;
    end_date: string;
    total_days: number;
}

export default function TeamCalendar({
    events,
    from,
    to,
}: {
    events: TeamEvent[];
    from: string;
    to: string;
}) {
    return (
        <AppLayout
            title="Kalender Tim per Site"
            subtitle={`Daftar rekan yang cuti/izin periode ${formatDateId(from)} – ${formatDateId(to)} (tanpa alasan medis / data sensitif).`}
        >
            <Card>
                {events.length === 0 ? (
                    <EmptyState icon={CalendarDays} title="Tidak ada jadwal cuti/izin mendatang" description="Seluruh anggota tim dalam cakupan Anda terjadwal masuk." />
                ) : (
                    <div className="overflow-x-auto">
                        <table className="min-w-full divide-y divide-slate-100 text-[13px]">
                            <thead className="bg-slate-50/70 text-left text-[11.5px] font-semibold tracking-wider text-slate-500 uppercase">
                                <tr>
                                    <th className="px-5 py-3">Karyawan</th>
                                    <th className="px-5 py-3">Site</th>
                                    <th className="px-5 py-3">Kategori</th>
                                    <th className="px-5 py-3">Tanggal</th>
                                    <th className="px-5 py-3 text-center">Durasi</th>
                                </tr>
                            </thead>
                            <tbody className="divide-y divide-slate-100 bg-white">
                                {events.map((ev) => (
                                    <tr key={ev.id}>
                                        <td className="px-5 py-3.5 font-semibold text-slate-900">{ev.employee_name}</td>
                                        <td className="px-5 py-3.5 text-slate-600">{ev.site_name}</td>
                                        <td className="px-5 py-3.5"><Badge tone="info">{ev.category_label}</Badge></td>
                                        <td className="px-5 py-3.5 tabular-nums text-slate-700">
                                            {formatDateId(ev.start_date)} – {formatDateId(ev.end_date)}
                                        </td>
                                        <td className="px-5 py-3.5 text-center font-medium tabular-nums">{ev.total_days} hari</td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                )}
            </Card>
        </AppLayout>
    );
}
