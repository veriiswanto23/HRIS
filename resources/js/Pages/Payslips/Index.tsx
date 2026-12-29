import { Download, FileText } from 'lucide-react';
import AppLayout from '@/Layouts/AppLayout';
import { Badge, Card, EmptyState } from '@/Components/UI';
import { formatDateId, formatPeriodId, formatRupiah } from '@/lib/format';

interface PayslipRow {
    id: number;
    period_month: string;
    pay_date: string | null;
    site_name: string;
    gross_income_idr: number;
    total_deduction_idr: number;
    pph21_idr: number;
    net_pay_idr: number;
    pdf_url: string;
}

export default function PayslipsIndex({ payslips }: { payslips: PayslipRow[] }) {
    return (
        <AppLayout
            title="Slip Gaji Saya"
            subtitle="Slip gaji digital hanya tersedia untuk periode payroll yang sudah dikunci."
        >
            {payslips.length === 0 ? (
                <Card>
                    <EmptyState
                        icon={FileText}
                        title="Belum ada slip gaji tersedia"
                        description="Slip gaji PDF akan muncul otomatis setelah HR/Finance mengunci periode payroll bulanan."
                    />
                </Card>
            ) : (
                <div className="grid grid-cols-1 gap-4 md:grid-cols-2 xl:grid-cols-3">
                    {payslips.map((slip) => (
                        <Card key={slip.id} className="flex flex-col justify-between p-5">
                            <div>
                                <div className="flex items-start justify-between gap-2">
                                    <div>
                                        <p className="text-[15px] font-bold text-slate-900">
                                            {formatPeriodId(slip.period_month)}
                                        </p>
                                        <p className="text-[12.5px] text-slate-500">
                                            {slip.site_name} · Bayar {formatDateId(slip.pay_date)}
                                        </p>
                                    </div>
                                    <Badge tone="brand">Terkunci</Badge>
                                </div>

                                <div className="mt-4 rounded-xl bg-slate-50 p-3.5">
                                    <p className="text-[11.5px] font-medium text-slate-500 uppercase tracking-wide">
                                        Gaji Bersih (Take Home Pay)
                                    </p>
                                    <p className="mt-1 text-2xl font-bold tabular-nums text-[#0f2d3e]">
                                        {formatRupiah(slip.net_pay_idr)}
                                    </p>
                                </div>

                                <dl className="mt-3.5 space-y-1.5 text-[13px]">
                                    <div className="flex justify-between">
                                        <dt className="text-slate-500">Penghasilan Bruto</dt>
                                        <dd className="font-medium tabular-nums text-slate-800">
                                            {formatRupiah(slip.gross_income_idr)}
                                        </dd>
                                    </div>
                                    <div className="flex justify-between">
                                        <dt className="text-slate-500">Total Potongan</dt>
                                        <dd className="font-medium tabular-nums text-rose-700">
                                            - {formatRupiah(slip.total_deduction_idr)}
                                        </dd>
                                    </div>
                                    <div className="flex justify-between border-t border-slate-100 pt-1.5">
                                        <dt className="text-slate-500">PPh 21</dt>
                                        <dd className="tabular-nums text-slate-700">
                                            {formatRupiah(slip.pph21_idr)}
                                        </dd>
                                    </div>
                                </dl>
                            </div>

                            <a
                                href={slip.pdf_url}
                                className="mt-5 inline-flex w-full items-center justify-center gap-2 rounded-lg bg-[#0f2d3e] px-4 py-2.5 text-[13.5px] font-medium text-white shadow-xs transition-colors hover:bg-[#164057]"
                            >
                                <Download className="h-4 w-4" />
                                <span>Unduh Slip Gaji PDF</span>
                            </a>
                        </Card>
                    ))}
                </div>
            )}
        </AppLayout>
    );
}
