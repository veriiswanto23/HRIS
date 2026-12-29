import React, { useState } from 'react';
import { router } from '@inertiajs/react';
import { Download, FileSpreadsheet } from 'lucide-react';
import AppLayout from '@/Layouts/AppLayout';
import { Badge, Button, Card, CardHeader, inputClass } from '@/Components/UI';

interface EmpRecap {
    employee_id: number;
    employee_number: string;
    full_name: string;
    office_name: string | null;
    region_name: string | null;
    site_name: string;
    scheduled_days: number;
    hadir: number;
    terlambat: number;
    total_late_minutes: number;
    alpha: number;
    libur: number;
    cuti: number;
    izin: number;
    sakit: number;
    tanpa_jadwal: number;
    total_worked_minutes: number;
    corrected_days: number;
    needs_review_days: number;
}

interface SiteRecap {
    site_code: string;
    site_name: string;
    region_name: string;
    office_name: string;
    employee_count: number;
    hadir: number;
    terlambat: number;
    alpha: number;
    libur: number;
    leave_count: number;
    total_worked_minutes: number;
    needs_review_days: number;
}

export default function AttendanceRecap({
    startDate,
    endDate,
    siteId,
    employeeRows,
    siteRows,
    sites,
}: {
    startDate: string;
    endDate: string;
    siteId: number | null;
    employeeRows: EmpRecap[];
    siteRows: SiteRecap[];
    sites: Array<{ id: number; code: string; name: string }>;
}) {
    const [start, setStart] = useState(startDate);
    const [end, setEnd] = useState(endDate);
    const [site, setSite] = useState(siteId ? String(siteId) : '');
    const [tab, setTab] = useState<'karyawan' | 'site'>('karyawan');

    const applyFilter = (e: React.FormEvent) => {
        e.preventDefault();
        router.get(
            route('attendance.recap'),
            { start_date: start, end_date: end, site_id: site || undefined },
            { preserveState: true, replace: true },
        );
    };

    const exportUrl = route('attendance.recap.export', {
        start_date: start,
        end_date: end,
        site_id: site || undefined,
    });

    return (
        <AppLayout
            title="Rekap Absensi &amp; Ekspor Excel"
            subtitle="Format kolom stabil & terdokumentasi sebagai input resmi Payroll Tahap 4."
            actions={
                <a href={exportUrl}>
                    <Button size="sm">
                        <Download className="h-4 w-4" />
                        Unduh Excel (.xlsx)
                    </Button>
                </a>
            }
        >
            <Card>
                <form onSubmit={applyFilter} className="flex flex-col gap-2.5 border-b border-slate-100 p-4 sm:flex-row sm:items-center">
                    <input type="date" value={start} onChange={(e) => setStart(e.target.value)} className={`${inputClass} sm:w-44`} />
                    <span className="text-center text-[13px] text-slate-400">s.d.</span>
                    <input type="date" value={end} onChange={(e) => setEnd(e.target.value)} className={`${inputClass} sm:w-44`} />
                    <select value={site} onChange={(e) => setSite(e.target.value)} className={`${inputClass} sm:w-64`}>
                        <option value="">Semua Site</option>
                        {sites.map((s) => (
                            <option key={s.id} value={s.id}>{s.name}</option>
                        ))}
                    </select>
                    <Button type="submit" variant="secondary" size="sm">Tampilkan</Button>
                </form>

                <div className="flex gap-1 border-b border-slate-100 px-5 pt-3">
                    <button
                        type="button"
                        onClick={() => setTab('karyawan')}
                        className={`border-b-2 px-4 py-2 text-[13px] font-semibold transition-colors ${
                            tab === 'karyawan'
                                ? 'border-[#0d9488] text-[#0f766e]'
                                : 'border-transparent text-slate-500 hover:text-slate-800'
                        }`}
                    >
                        Per Karyawan ({employeeRows.length})
                    </button>
                    <button
                        type="button"
                        onClick={() => setTab('site')}
                        className={`border-b-2 px-4 py-2 text-[13px] font-semibold transition-colors ${
                            tab === 'site'
                                ? 'border-[#0d9488] text-[#0f766e]'
                                : 'border-transparent text-slate-500 hover:text-slate-800'
                        }`}
                    >
                        Per Site ({siteRows.length})
                    </button>
                </div>

                {tab === 'karyawan' ? (
                    <div className="overflow-x-auto">
                        <table className="min-w-full divide-y divide-slate-100 text-[12.5px]">
                            <thead className="bg-slate-50/70 text-left text-[11px] font-semibold tracking-wider text-slate-500 uppercase">
                                <tr>
                                    <th className="px-4 py-3">Karyawan</th>
                                    <th className="px-4 py-3">Site</th>
                                    <th className="px-3 py-3 text-center">Jadwal</th>
                                    <th className="px-3 py-3 text-center">Hadir</th>
                                    <th className="px-3 py-3 text-center">Terlambat</th>
                                    <th className="px-3 py-3 text-center">Menit Telat</th>
                                    <th className="px-3 py-3 text-center">Alpha</th>
                                    <th className="px-3 py-3 text-center">Libur</th>
                                    <th className="px-3 py-3 text-center">Jam Kerja</th>
                                    <th className="px-3 py-3 text-center">Koreksi</th>
                                    <th className="px-3 py-3 text-center">Tinjau</th>
                                </tr>
                            </thead>
                            <tbody className="divide-y divide-slate-100 bg-white tabular-nums">
                                {employeeRows.map((r) => (
                                    <tr key={r.employee_id} className="hover:bg-slate-50/60">
                                        <td className="px-4 py-3">
                                            <p className="font-semibold text-slate-900">{r.full_name}</p>
                                            <p className="font-mono text-[11px] text-slate-500">{r.employee_number}</p>
                                        </td>
                                        <td className="px-4 py-3 text-slate-600">{r.site_name}</td>
                                        <td className="px-3 py-3 text-center">{r.scheduled_days}</td>
                                        <td className="px-3 py-3 text-center font-medium text-emerald-700">{r.hadir}</td>
                                        <td className="px-3 py-3 text-center font-medium text-amber-700">{r.terlambat}</td>
                                        <td className="px-3 py-3 text-center text-slate-600">{r.total_late_minutes}</td>
                                        <td className="px-3 py-3 text-center font-medium text-rose-700">{r.alpha}</td>
                                        <td className="px-3 py-3 text-center text-slate-500">{r.libur}</td>
                                        <td className="px-3 py-3 text-center font-medium">{(r.total_worked_minutes / 60).toFixed(1)} j</td>
                                        <td className="px-3 py-3 text-center">{r.corrected_days > 0 ? <Badge tone="info">{r.corrected_days}</Badge> : '0'}</td>
                                        <td className="px-3 py-3 text-center">{r.needs_review_days > 0 ? <Badge tone="warning">{r.needs_review_days}</Badge> : '0'}</td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                ) : (
                    <div className="overflow-x-auto">
                        <table className="min-w-full divide-y divide-slate-100 text-[13px]">
                            <thead className="bg-slate-50/70 text-left text-[11.5px] font-semibold tracking-wider text-slate-500 uppercase">
                                <tr>
                                    <th className="px-5 py-3">Site</th>
                                    <th className="px-5 py-3">Wilayah / Kantor</th>
                                    <th className="px-4 py-3 text-center">Karyawan</th>
                                    <th className="px-4 py-3 text-center">Hadir</th>
                                    <th className="px-4 py-3 text-center">Terlambat</th>
                                    <th className="px-4 py-3 text-center">Alpha</th>
                                    <th className="px-4 py-3 text-center">Jam Kerja</th>
                                    <th className="px-4 py-3 text-center">Perlu Tinjau</th>
                                </tr>
                            </thead>
                            <tbody className="divide-y divide-slate-100 bg-white tabular-nums">
                                {siteRows.map((s, idx) => (
                                    <tr key={idx} className="hover:bg-slate-50/60">
                                        <td className="px-5 py-3.5">
                                            <p className="font-semibold text-slate-900">{s.site_name}</p>
                                            <p className="font-mono text-[11.5px] text-slate-500">{s.site_code}</p>
                                        </td>
                                        <td className="px-5 py-3.5 text-slate-600">{s.region_name} · {s.office_name}</td>
                                        <td className="px-4 py-3.5 text-center">{s.employee_count}</td>
                                        <td className="px-4 py-3.5 text-center text-emerald-700 font-medium">{s.hadir}</td>
                                        <td className="px-4 py-3.5 text-center text-amber-700 font-medium">{s.terlambat}</td>
                                        <td className="px-4 py-3.5 text-center text-rose-700 font-medium">{s.alpha}</td>
                                        <td className="px-4 py-3.5 text-center font-medium">{(s.total_worked_minutes / 60).toFixed(1)} j</td>
                                        <td className="px-4 py-3.5 text-center">{s.needs_review_days > 0 ? <Badge tone="warning">{s.needs_review_days}</Badge> : '0'}</td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                )}

                <CardHeader
                    title="Dokumentasi Kolom Ekspor Excel (.xlsx)"
                    description="File berisi 2 sheet: 'Rekap per Karyawan' (20 kolom stabil: periode_awal s.d. perlu_tinjauan) dan 'Rekap per Site' (14 kolom). Format ini dipakai sebagai input resmi Payroll Tahap 4."
                    action={<FileSpreadsheet className="h-4 w-4 text-[#0d9488]" />}
                    className="border-t border-b-0 bg-slate-50/60"
                />
            </Card>
        </AppLayout>
    );
}
