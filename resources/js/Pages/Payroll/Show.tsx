import React from 'react';
import { Link, router } from '@inertiajs/react';
import {
    AlertTriangle,
    ArrowLeft,
    Banknote,
    Calculator,
    CheckCircle2,
    Download,
    Eye,
    FileText,
    Lock,
    Wallet,
} from 'lucide-react';
import AppLayout from '@/Layouts/AppLayout';
import { Badge, Button, Card, CardHeader, EmptyState, StatCard } from '@/Components/UI';
import { formatDateId, formatPeriodId, formatRupiah } from '@/lib/format';
import { confirmAction } from '@/lib/swal';

interface PayrollPeriod {
    id: number;
    period_month: string;
    start_date: string;
    end_date: string;
    pay_date: string;
    status: string;
    include_thr: boolean;
    total_gross_idr: number;
    total_deduction_idr: number;
    total_net_pay_idr: number;
    total_company_cost_idr: number;
    locked_at?: string | null;
    notes?: string | null;
}

interface PayrollItemRow {
    id: number;
    employee_id: number;
    employee_number: string | null;
    employee_name: string | null;
    office_name: string | null;
    region_name: string | null;
    site_name: string;
    worked_days: number;
    alpha_days: number;
    gross_income_idr: number;
    overtime_idr: number;
    thr_bonus_idr: number;
    bpjs_emp_total_idr: number;
    bpjs_comp_total_idr: number;
    pph21_idr: number;
    ptkp_status: string;
    ter_rate_percent: string;
    loan_deduction_idr: number;
    total_deduction_idr: number;
    net_pay_idr: number;
    total_company_cost_idr: number;
    anomalies: string[];
    bank_name: string | null;
    bank_account_masked: string | null;
    payslip_url: string | null;
}

interface RegionRecap {
    name: string;
    count: number;
    total_gross_idr: number;
    total_net_pay_idr: number;
    total_company_cost_idr: number;
}

const STEPS = [
    { key: 'draft', label: 'Draft' },
    { key: 'dihitung', label: 'Dihitung' },
    { key: 'ditinjau', label: 'Ditinjau' },
    { key: 'disetujui', label: 'Disetujui' },
    { key: 'terkunci', label: 'Terkunci' },
];

export default function PayrollShow({
    period,
    items,
    byRegion,
    canExportBank,
    bankSummary,
}: {
    period: PayrollPeriod;
    items: PayrollItemRow[];
    byRegion: RegionRecap[];
    canExportBank: boolean;
    bankSummary: {
        recipient_count: number;
        total_transfer_idr: number;
    };
}) {
    const isLocked = period.status === 'terkunci';
    const currentStepIdx = STEPS.findIndex((s) => s.key === period.status);
    const anomaliesCount = items.filter((i) => i.anomalies && i.anomalies.length > 0).length;

    const triggerAction = async (routeName: string, confirmMsg?: string) => {
        if (confirmMsg) {
            const ok = await confirmAction({
                title: 'Konfirmasi Proses Payroll',
                text: confirmMsg,
                confirmText: 'Ya, Lanjutkan',
                icon: 'warning',
                tone: 'warning',
            });
            if (!ok) return;
        }
        router.post(route(routeName, period.id));
    };

    return (
        <AppLayout
            title={`Payroll ${formatPeriodId(period.period_month)}`}
            subtitle={`${formatDateId(period.start_date)} – ${formatDateId(period.end_date)} · Tanggal bayar ${formatDateId(period.pay_date)}`}
            actions={
                <Link
                    href={route('payroll.index')}
                    className="inline-flex items-center gap-1.5 rounded-lg border border-slate-300 bg-white px-3 py-1.5 text-[12.5px] font-medium text-slate-700 hover:bg-slate-50"
                >
                    <ArrowLeft className="h-3.5 w-3.5" />
                    <span>Kembali</span>
                </Link>
            }
        >
            {/* Status Stepper + Actions */}
            <Card className="mb-5 p-5">
                <div className="flex flex-col gap-4 lg:flex-row lg:items-center lg:justify-between">
                    <div className="flex flex-wrap items-center gap-2">
                        {STEPS.map((step, idx) => {
                            const done = idx < currentStepIdx || (isLocked && idx === currentStepIdx);
                            const current = idx === currentStepIdx;
                            return (
                                <React.Fragment key={step.key}>
                                    <div
                                        className={`inline-flex items-center gap-1.5 rounded-full px-3 py-1 text-[12.5px] font-medium ${
                                            done
                                                ? 'bg-[#0f2d3e] text-white'
                                                : current
                                                  ? 'bg-teal-50 text-teal-800 ring-1 ring-teal-300'
                                                  : 'bg-slate-100 text-slate-400'
                                        }`}
                                    >
                                        {done && <CheckCircle2 className="h-3.5 w-3.5" />}
                                        <span>{step.label}</span>
                                    </div>
                                    {idx < STEPS.length - 1 && (
                                        <span className="text-slate-300">→</span>
                                    )}
                                </React.Fragment>
                            );
                        })}
                    </div>

                    <div className="flex flex-wrap items-center gap-2">
                        {!isLocked && (
                            <>
                                <Button
                                    size="sm"
                                    variant="secondary"
                                    onClick={() => triggerAction('payroll.calculate')}
                                >
                                    <Calculator className="h-4 w-4" />
                                    Hitung Ulang
                                </Button>
                                {period.status === 'dihitung' && (
                                    <Button
                                        size="sm"
                                        variant="secondary"
                                        onClick={() => triggerAction('payroll.review')}
                                    >
                                        <Eye className="h-4 w-4" />
                                        Tandai Ditinjau
                                    </Button>
                                )}
                                {['dihitung', 'ditinjau'].includes(period.status) && (
                                    <Button
                                        size="sm"
                                        variant="secondary"
                                        onClick={() => triggerAction('payroll.approve')}
                                    >
                                        <CheckCircle2 className="h-4 w-4" />
                                        Setujui
                                    </Button>
                                )}
                                {['dihitung', 'ditinjau', 'disetujui'].includes(period.status) && (
                                    <Button
                                        size="sm"
                                        variant="danger"
                                        onClick={() =>
                                            triggerAction(
                                                'payroll.lock',
                                                `Kunci permanen payroll ${period.period_month}? Setelah dikunci, data tidak dapat diubah dan saldo kasbon akan dipotong secara aktual.`,
                                            )
                                        }
                                    >
                                        <Lock className="h-4 w-4" />
                                        Kunci Permanen
                                    </Button>
                                )}
                            </>
                        )}
                        {isLocked && (
                            <Badge tone="brand">
                                <Lock className="h-3 w-3" />
                                Terkunci Permanen
                            </Badge>
                        )}
                    </div>
                </div>
            </Card>

            {/* KPI Cards */}
            <div className="mb-5 grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-4">
                <StatCard
                    label="Total Penghasilan Bruto"
                    value={formatRupiah(period.total_gross_idr)}
                    hint={`${items.length} karyawan`}
                    icon={Banknote}
                />
                <StatCard
                    label="Total Potongan"
                    value={formatRupiah(period.total_deduction_idr)}
                    hint="BPJS Karyawan + PPh 21 + Kasbon + Alpha"
                    icon={Wallet}
                    tone="warning"
                />
                <StatCard
                    label="Total Gaji Bersih (THP)"
                    value={formatRupiah(period.total_net_pay_idr)}
                    hint="Nominal bersih dibayarkan"
                    icon={CheckCircle2}
                    tone="accent"
                />
                <StatCard
                    label="Total Biaya Perusahaan"
                    value={formatRupiah(period.total_company_cost_idr)}
                    hint={anomaliesCount > 0 ? `${anomaliesCount} item dengan catatan anomali` : 'Tidak ada anomali'}
                    icon={AlertTriangle}
                    tone={anomaliesCount > 0 ? 'danger' : 'default'}
                />
            </div>

            {/* Bank Transfer Checksum Card (ketika terkunci) */}
            {isLocked && (
                <Card className="mb-5 border-teal-200 bg-teal-50/40 p-5">
                    <div className="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
                        <div>
                            <h3 className="text-[14.5px] font-semibold text-[#0f2d3e]">
                                File Transfer Bank (CSV Universal / BCA KlikBisnis)
                            </h3>
                            <p className="mt-1 text-[13px] text-slate-600 tabular-nums">
                                Checksum: <span className="font-semibold">{bankSummary.recipient_count}</span> penerima · Total nominal{' '}
                                <span className="font-semibold text-slate-900">
                                    {formatRupiah(bankSummary.total_transfer_idr)}
                                </span>{' '}
                                (identik dengan total gaji bersih periode terkunci).
                            </p>
                        </div>
                        {canExportBank ? (
                            <a
                                href={route('payroll.bank-export', period.id)}
                                className="inline-flex shrink-0 items-center gap-2 rounded-lg bg-[#0f2d3e] px-4 py-2 text-[13px] font-medium text-white shadow-xs hover:bg-[#164057]"
                            >
                                <Download className="h-4 w-4" />
                                <span>Unduh CSV Transfer Bank</span>
                            </a>
                        ) : (
                            <Badge tone="neutral">Khusus Finance / Super Admin</Badge>
                        )}
                    </div>
                </Card>
            )}

            {/* Rekap per Wilayah */}
            {byRegion.length > 0 && (
                <Card className="mb-5">
                    <CardHeader
                        title="Rekap Biaya Payroll per Wilayah"
                        description="Distribusi penghasilan bruto, gaji bersih, dan total beban perusahaan."
                    />
                    <div className="overflow-x-auto">
                        <table className="w-full min-w-[640px] text-left text-[13px]">
                            <thead className="border-b border-slate-100 bg-slate-50/70 text-[11.5px] font-semibold tracking-wide text-slate-500 uppercase">
                                <tr>
                                    <th className="px-5 py-3">Wilayah</th>
                                    <th className="px-4 py-3 text-right">Karyawan</th>
                                    <th className="px-4 py-3 text-right">Total Bruto</th>
                                    <th className="px-4 py-3 text-right">Total Gaji Bersih</th>
                                    <th className="px-5 py-3 text-right">Total Biaya Perusahaan</th>
                                </tr>
                            </thead>
                            <tbody className="divide-y divide-slate-100">
                                {byRegion.map((r) => (
                                    <tr key={r.name}>
                                        <td className="px-5 py-3 font-medium text-slate-800">{r.name}</td>
                                        <td className="px-4 py-3 text-right tabular-nums">{r.count}</td>
                                        <td className="px-4 py-3 text-right tabular-nums">
                                            {formatRupiah(r.total_gross_idr)}
                                        </td>
                                        <td className="px-4 py-3 text-right font-semibold tabular-nums">
                                            {formatRupiah(r.total_net_pay_idr)}
                                        </td>
                                        <td className="px-5 py-3 text-right tabular-nums text-slate-600">
                                            {formatRupiah(r.total_company_cost_idr)}
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                </Card>
            )}

            {/* Tabel Rincian Karyawan */}
            <Card>
                <CardHeader
                    title="Rincian Payroll per Karyawan"
                    description={
                        isLocked
                            ? 'Slip gaji PDF tersedia untuk setiap karyawan karena periode sudah terkunci.'
                            : 'Klik "Hitung Ulang" bila ada pembaruan absensi, lembur, atau penyesuaian.'
                    }
                />
                {items.length === 0 ? (
                    <EmptyState
                        icon={Calculator}
                        title="Belum ada item payroll"
                        description='Klik tombol "Hitung Ulang" di atas untuk menghasilkan rincian gaji karyawan aktif.'
                    />
                ) : (
                    <div className="overflow-x-auto">
                        <table className="w-full min-w-[940px] text-left text-[12.5px]">
                            <thead className="border-b border-slate-100 bg-slate-50/70 text-[11px] font-semibold tracking-wide text-slate-500 uppercase">
                                <tr>
                                    <th className="px-4 py-3">Karyawan / Site</th>
                                    <th className="px-2.5 py-3 text-right">H/A</th>
                                    <th className="px-2.5 py-3 text-right">Bruto</th>
                                    <th className="px-2.5 py-3 text-right">Lembur</th>
                                    <th className="px-2.5 py-3 text-right">BPJS</th>
                                    <th className="px-2.5 py-3 text-right">PPh 21</th>
                                    <th className="px-2.5 py-3 text-right">Kasbon</th>
                                    <th className="px-2.5 py-3 text-right">THP</th>
                                    <th className="px-2.5 py-3">Rekening / Anomali</th>
                                    <th className="px-4 py-3 text-right">Slip</th>
                                </tr>
                            </thead>
                            <tbody className="divide-y divide-slate-100">
                                {items.map((item) => (
                                    <tr key={item.id} className="align-top hover:bg-slate-50/60">
                                        <td className="px-4 py-3">
                                            <div className="font-semibold text-slate-900">
                                                {item.employee_name}
                                            </div>
                                            <div className="font-mono text-[11px] text-slate-500">
                                                {item.employee_number} · {item.site_name}
                                            </div>
                                        </td>
                                        <td className="px-2.5 py-3 text-right whitespace-nowrap tabular-nums text-slate-700">
                                            {item.worked_days}/{item.alpha_days}
                                        </td>
                                        <td className="px-2.5 py-3 text-right whitespace-nowrap tabular-nums">
                                            {formatRupiah(item.gross_income_idr)}
                                        </td>
                                        <td className="px-2.5 py-3 text-right whitespace-nowrap tabular-nums text-slate-600">
                                            {formatRupiah(item.overtime_idr)}
                                        </td>
                                        <td className="px-2.5 py-3 text-right whitespace-nowrap tabular-nums text-slate-600">
                                            {formatRupiah(item.bpjs_emp_total_idr)}
                                        </td>
                                        <td className="px-2.5 py-3 text-right whitespace-nowrap tabular-nums">
                                            <div>{formatRupiah(item.pph21_idr)}</div>
                                            <div className="text-[10.5px] text-slate-400">
                                                {item.ptkp_status} ({item.ter_rate_percent}%)
                                            </div>
                                        </td>
                                        <td className="px-2.5 py-3 text-right whitespace-nowrap tabular-nums text-slate-600">
                                            {formatRupiah(item.loan_deduction_idr)}
                                        </td>
                                        <td className="px-2.5 py-3 text-right font-semibold whitespace-nowrap tabular-nums text-slate-900">
                                            {formatRupiah(item.net_pay_idr)}
                                        </td>
                                        <td className="px-2.5 py-3">
                                            <div className="text-[11.5px] whitespace-nowrap text-slate-600">
                                                {item.bank_name ? `${item.bank_name} ${item.bank_account_masked ?? ''}` : '—'}
                                            </div>
                                            {item.anomalies.length > 0 && (
                                                <div className="mt-1 space-y-1">
                                                    {item.anomalies.map((msg, i) => (
                                                        <Badge key={i} tone="warning" className="whitespace-normal">
                                                            {msg}
                                                        </Badge>
                                                    ))}
                                                </div>
                                            )}
                                        </td>
                                        <td className="px-4 py-3 text-right">
                                            {item.payslip_url ? (
                                                <a
                                                    href={item.payslip_url}
                                                    className="inline-flex items-center gap-1 rounded-md border border-slate-200 bg-white px-2.5 py-1 text-[11.5px] font-medium text-[#0f2d3e] hover:bg-slate-50"
                                                >
                                                    <FileText className="h-3.5 w-3.5" />
                                                    PDF
                                                </a>
                                            ) : (
                                                <span className="text-[11px] text-slate-400">Belum dikunci</span>
                                            )}
                                        </td>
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
