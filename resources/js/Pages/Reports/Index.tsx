import { router } from '@inertiajs/react';
import {
    AlertTriangle,
    BarChart3,
    Download,
    FileSpreadsheet,
    FileText,
    ShieldAlert,
    Users,
} from 'lucide-react';
import AppLayout from '@/Layouts/AppLayout';
import { Badge, Card, CardHeader, EmptyState, inputClass } from '@/Components/UI';
import { formatDateId, formatPeriodId, formatRupiah } from '@/lib/format';

interface HeadcountRow {
    id: number;
    code: string;
    name: string;
    region_name: string | null;
    office_name: string | null;
    headcount: number;
}

interface ExpiringContractRow {
    employee_number: string;
    full_name: string;
    site_name: string;
    contract_end_date: string | null;
}

interface InactiveBpjsRow {
    employee_number: string;
    full_name: string;
    site_name: string;
}

interface PayrollBySiteRow {
    site_name: string;
    count: number;
    total_gross_idr: number;
    total_net_pay_idr: number;
    total_company_cost_idr: number;
}

interface BpjsTaxSummary {
    period_month: string;
    bpjs_kes_emp_idr: number;
    bpjs_kes_comp_idr: number;
    bpjs_jht_emp_idr: number;
    bpjs_jht_comp_idr: number;
    bpjs_jp_emp_idr: number;
    bpjs_jp_comp_idr: number;
    bpjs_jkk_comp_idr: number;
    bpjs_jkm_comp_idr: number;
    pph21_idr: number;
}

interface TurnoverRow {
    name: string;
    aktif: number;
    keluar: number;
}

export default function ReportsIndex({
    periodMonth,
    periods,
    canViewPayroll,
    headcountBySite,
    expiringContracts,
    inactiveBpjs,
    payrollBySite,
    bpjsTaxSummary,
    turnoverByRegion,
}: {
    periodMonth: string;
    periods: string[];
    canViewPayroll: boolean;
    headcountBySite: HeadcountRow[];
    expiringContracts: ExpiringContractRow[];
    inactiveBpjs: InactiveBpjsRow[];
    payrollBySite: PayrollBySiteRow[];
    bpjsTaxSummary: BpjsTaxSummary | null;
    turnoverByRegion: TurnoverRow[];
}) {
    const handlePeriodChange = (val: string) => {
        router.get(route('reports.index'), { period: val }, { preserveState: true });
    };

    const totalBpjs = bpjsTaxSummary
        ? bpjsTaxSummary.bpjs_kes_emp_idr +
          bpjsTaxSummary.bpjs_kes_comp_idr +
          bpjsTaxSummary.bpjs_jht_emp_idr +
          bpjsTaxSummary.bpjs_jht_comp_idr +
          bpjsTaxSummary.bpjs_jp_emp_idr +
          bpjsTaxSummary.bpjs_jp_comp_idr +
          bpjsTaxSummary.bpjs_jkk_comp_idr +
          bpjsTaxSummary.bpjs_jkm_comp_idr
        : 0;

    return (
        <AppLayout
            title="Laporan & Analitik"
            subtitle="Ringkasan headcount, kontrak jatuh tempo, turnover wilayah, serta biaya payroll & iuran BPJS/PPh 21."
            actions={
                periods.length > 0 ? (
                    <select
                        className={`${inputClass} w-auto py-1.5 text-[12.5px]`}
                        value={periodMonth}
                        onChange={(e) => handlePeriodChange(e.target.value)}
                        aria-label="Pilih periode laporan"
                    >
                        {periods.map((p) => (
                            <option key={p} value={p}>
                                {formatPeriodId(p)}
                            </option>
                        ))}
                    </select>
                ) : undefined
            }
        >
            <div className="space-y-5">
                {/* Headcount per Site */}
                <Card>
                    <CardHeader
                        title="Headcount Aktif per Site"
                        description="Jumlah karyawan aktif berdasarkan penempatan saat ini (dibatasi cakupan wilayah untuk Supervisor)."
                        action={
                            <div className="flex flex-wrap gap-2">
                                <a
                                    href={route('reports.headcount.export', 'xlsx')}
                                    className="inline-flex items-center gap-1.5 rounded-lg border border-slate-300 bg-white px-3 py-1.5 text-[12.5px] font-medium text-slate-700 hover:bg-slate-50"
                                >
                                    <FileSpreadsheet className="h-3.5 w-3.5 text-emerald-700" />
                                    <span>Ekspor Excel</span>
                                </a>
                                <a
                                    href={route('reports.headcount.export', 'pdf')}
                                    className="inline-flex items-center gap-1.5 rounded-lg border border-slate-300 bg-white px-3 py-1.5 text-[12.5px] font-medium text-slate-700 hover:bg-slate-50"
                                >
                                    <FileText className="h-3.5 w-3.5 text-rose-700" />
                                    <span>Ekspor PDF</span>
                                </a>
                            </div>
                        }
                    />
                    <div className="overflow-x-auto">
                        <table className="w-full min-w-[640px] text-left text-[13px]">
                            <thead className="border-b border-slate-100 bg-slate-50/70 text-[11.5px] font-semibold tracking-wide text-slate-500 uppercase">
                                <tr>
                                    <th className="px-5 py-3">Kode</th>
                                    <th className="px-4 py-3">Site</th>
                                    <th className="px-4 py-3">Wilayah</th>
                                    <th className="px-4 py-3">Kantor</th>
                                    <th className="px-5 py-3 text-right">Headcount</th>
                                </tr>
                            </thead>
                            <tbody className="divide-y divide-slate-100">
                                {headcountBySite.map((row) => (
                                    <tr key={row.id}>
                                        <td className="px-5 py-3 font-mono text-[12px] text-slate-600">
                                            {row.code}
                                        </td>
                                        <td className="px-4 py-3 font-medium text-slate-900">{row.name}</td>
                                        <td className="px-4 py-3 text-slate-600">{row.region_name || '—'}</td>
                                        <td className="px-4 py-3 text-slate-600">{row.office_name || '—'}</td>
                                        <td className="px-5 py-3 text-right font-bold tabular-nums text-[#0f2d3e]">
                                            {row.headcount}
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                </Card>

                {/* Payroll by Site & BPJS/Tax Summary (Khusus HR / Finance / Super Admin) */}
                {canViewPayroll && bpjsTaxSummary && (
                    <div className="grid grid-cols-1 gap-5 xl:grid-cols-2">
                        <Card>
                            <CardHeader
                                title={`Biaya Payroll per Site (${formatPeriodId(periodMonth)})`}
                                description="Distribusi bruto, gaji bersih, dan beban perusahaan."
                            />
                            <div className="overflow-x-auto">
                                <table className="w-full text-left text-[12.5px]">
                                    <thead className="border-b border-slate-100 bg-slate-50/70 text-[11px] font-semibold tracking-wide text-slate-500 uppercase">
                                        <tr>
                                            <th className="px-5 py-3">Site</th>
                                            <th className="px-3 py-3 text-right">Kary.</th>
                                            <th className="px-3 py-3 text-right">Gaji Bersih</th>
                                            <th className="px-5 py-3 text-right">Biaya Persh.</th>
                                        </tr>
                                    </thead>
                                    <tbody className="divide-y divide-slate-100">
                                        {payrollBySite.map((row) => (
                                            <tr key={row.site_name}>
                                                <td className="px-5 py-2.5 font-medium text-slate-800">
                                                    {row.site_name}
                                                </td>
                                                <td className="px-3 py-2.5 text-right tabular-nums">{row.count}</td>
                                                <td className="px-3 py-2.5 text-right tabular-nums">
                                                    {formatRupiah(row.total_net_pay_idr)}
                                                </td>
                                                <td className="px-5 py-2.5 text-right font-semibold tabular-nums text-slate-900">
                                                    {formatRupiah(row.total_company_cost_idr)}
                                                </td>
                                            </tr>
                                        ))}
                                    </tbody>
                                </table>
                            </div>
                        </Card>

                        <Card>
                            <CardHeader
                                title={`Rekap BPJS & PPh 21 (${formatPeriodId(periodMonth)})`}
                                description="Kewajiban setor BPJS Kesehatan, Ketenagakerjaan, dan PPh 21 TER."
                            />
                            <div className="p-5">
                                <dl className="space-y-2 text-[13px]">
                                    <div className="flex justify-between">
                                        <dt className="text-slate-600">BPJS Kesehatan (Karyawan / Perusahaan)</dt>
                                        <dd className="tabular-nums font-medium">
                                            {formatRupiah(bpjsTaxSummary.bpjs_kes_emp_idr)} /{' '}
                                            {formatRupiah(bpjsTaxSummary.bpjs_kes_comp_idr)}
                                        </dd>
                                    </div>
                                    <div className="flex justify-between">
                                        <dt className="text-slate-600">BPJS JHT (Karyawan / Perusahaan)</dt>
                                        <dd className="tabular-nums font-medium">
                                            {formatRupiah(bpjsTaxSummary.bpjs_jht_emp_idr)} /{' '}
                                            {formatRupiah(bpjsTaxSummary.bpjs_jht_comp_idr)}
                                        </dd>
                                    </div>
                                    <div className="flex justify-between">
                                        <dt className="text-slate-600">BPJS JP (Karyawan / Perusahaan)</dt>
                                        <dd className="tabular-nums font-medium">
                                            {formatRupiah(bpjsTaxSummary.bpjs_jp_emp_idr)} /{' '}
                                            {formatRupiah(bpjsTaxSummary.bpjs_jp_comp_idr)}
                                        </dd>
                                    </div>
                                    <div className="flex justify-between">
                                        <dt className="text-slate-600">BPJS JKK &amp; JKM (Perusahaan)</dt>
                                        <dd className="tabular-nums font-medium">
                                            {formatRupiah(bpjsTaxSummary.bpjs_jkk_comp_idr)} /{' '}
                                            {formatRupiah(bpjsTaxSummary.bpjs_jkm_comp_idr)}
                                        </dd>
                                    </div>
                                    <div className="flex justify-between border-t border-slate-100 pt-2.5 text-[14px] font-semibold text-slate-900">
                                        <dt>Total Setoran BPJS</dt>
                                        <dd className="tabular-nums">{formatRupiah(totalBpjs)}</dd>
                                    </div>
                                    <div className="flex justify-between rounded-lg bg-slate-50 px-3 py-2 text-[14px] font-bold text-[#0f2d3e]">
                                        <dt>Total PPh 21 Dipotong</dt>
                                        <dd className="tabular-nums">{formatRupiah(bpjsTaxSummary.pph21_idr)}</dd>
                                    </div>
                                </dl>
                            </div>
                        </Card>
                    </div>
                )}

                {/* Kontrak Jatuh Tempo, BPJS Tidak Aktif, Turnover */}
                <div className="grid grid-cols-1 gap-5 lg:grid-cols-3">
                    <Card>
                        <CardHeader title="Kontrak Akan Habis (60 Hari)" />
                        {expiringContracts.length === 0 ? (
                            <EmptyState
                                icon={Users}
                                title="Aman"
                                description="Tidak ada kontrak PKWT berakhir dalam 60 hari ke depan."
                            />
                        ) : (
                            <ul className="divide-y divide-slate-100 px-5 py-2">
                                {expiringContracts.map((e) => (
                                    <li key={e.employee_number} className="flex items-center justify-between py-2.5 text-[13px]">
                                        <div>
                                            <p className="font-medium text-slate-900">{e.full_name}</p>
                                            <p className="text-[11.5px] text-slate-500">{e.site_name}</p>
                                        </div>
                                        <Badge tone="warning">{formatDateId(e.contract_end_date)}</Badge>
                                    </li>
                                ))}
                            </ul>
                        )}
                    </Card>

                    {canViewPayroll && (
                        <Card>
                            <CardHeader title="BPJS Belum Aktif Lengkap" />
                            {inactiveBpjs.length === 0 ? (
                                <EmptyState
                                    icon={ShieldAlert}
                                    title="Lengkap"
                                    description="Seluruh karyawan aktif terdaftar BPJS Kesehatan & TK."
                                />
                            ) : (
                                <ul className="divide-y divide-slate-100 px-5 py-2">
                                    {inactiveBpjs.map((e) => (
                                        <li key={e.employee_number} className="flex items-center justify-between py-2.5 text-[13px]">
                                            <div>
                                                <p className="font-medium text-slate-900">{e.full_name}</p>
                                                <p className="text-[11.5px] text-slate-500">
                                                    {e.employee_number} · {e.site_name}
                                                </p>
                                            </div>
                                            <Badge tone="danger">Perlu Cek</Badge>
                                        </li>
                                    ))}
                                </ul>
                            )}
                        </Card>
                    )}

                    <Card>
                        <CardHeader title="Turnover per Wilayah" />
                        {turnoverByRegion.length === 0 ? (
                            <EmptyState icon={BarChart3} title="Belum ada data" description="Data wilayah kosong." />
                        ) : (
                            <ul className="divide-y divide-slate-100 px-5 py-2">
                                {turnoverByRegion.map((r) => (
                                    <li key={r.name} className="flex items-center justify-between py-2.5 text-[13px]">
                                        <span className="font-medium text-slate-800">{r.name}</span>
                                        <div className="flex items-center gap-2 text-[12px] tabular-nums">
                                            <Badge tone="success">{r.aktif} aktif</Badge>
                                            <Badge tone={r.keluar > 0 ? 'danger' : 'neutral'}>
                                                {r.keluar} keluar
                                            </Badge>
                                        </div>
                                    </li>
                                ))}
                            </ul>
                        )}
                    </Card>
                </div>

                {!canViewPayroll && (
                    <div className="flex items-center gap-2 rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-[13px] text-amber-800">
                        <AlertTriangle className="h-4 w-4 shrink-0" />
                        <span>
                            Laporan biaya payroll serta rekap BPJS/PPh 21 hanya ditampilkan untuk HR, Finance, dan Super Admin.
                        </span>
                    </div>
                )}

                <div className="flex items-center gap-1.5 text-[12px] text-slate-400">
                    <Download className="h-3.5 w-3.5" />
                    <span>Seluruh ekspor Excel/PDF dihitung langsung dari data PostgreSQL aktif sesuai hak akses.</span>
                </div>
            </div>
        </AppLayout>
    );
}
