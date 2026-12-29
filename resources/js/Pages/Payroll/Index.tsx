import { useState } from 'react';
import { Link, useForm } from '@inertiajs/react';
import {
    AlertCircle,
    ArrowRight,
    Banknote,
    Calendar,
    Plus,
    Settings2,
    Wallet,
} from 'lucide-react';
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
import { formatDateId, formatPeriodId, formatRupiah } from '@/lib/format';
import type { Paginated } from '@/types';

interface PayrollPeriodRow {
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
    items_count: number;
    notes?: string | null;
}

interface PayrollParameterRow {
    id: number;
    key: string;
    value: string;
    value_type: string;
    effective_date: string;
    source?: string | null;
    description?: string | null;
}

interface PtkpRow {
    id: number;
    status: string;
    annual_amount_idr: number;
    ter_category: string;
    effective_date: string;
}

interface LoanRow {
    id: number;
    loan_number: string;
    principal_idr: number;
    installment_idr: number;
    remaining_balance_idr: number;
    start_period: string;
    status: string;
    notes?: string | null;
    employee?: { id: number; employee_number: string; full_name: string };
}

interface AdjustmentRow {
    id: number;
    reference_period_month: string;
    target_period_month: string;
    type: 'tambah' | 'kurang';
    amount_idr: number;
    reason: string;
    is_applied: boolean;
    employee?: { id: number; employee_number: string; full_name: string };
}

interface EmployeeOption {
    id: number;
    employee_number: string;
    full_name: string;
}

function periodStatusTone(status: string): 'neutral' | 'info' | 'warning' | 'success' | 'brand' {
    switch (status) {
        case 'terkunci':
            return 'brand';
        case 'disetujui':
            return 'success';
        case 'ditinjau':
            return 'info';
        case 'dihitung':
            return 'warning';
        default:
            return 'neutral';
    }
}

function periodStatusLabel(status: string): string {
    switch (status) {
        case 'terkunci':
            return 'Terkunci';
        case 'disetujui':
            return 'Disetujui';
        case 'ditinjau':
            return 'Ditinjau';
        case 'dihitung':
            return 'Dihitung';
        default:
            return 'Draft';
    }
}

export default function PayrollIndex({
    periods,
    parameters,
    ptkpRates,
    loans,
    adjustments,
    employees,
    canManage,
}: {
    periods: Paginated<PayrollPeriodRow>;
    parameters: PayrollParameterRow[];
    ptkpRates: PtkpRow[];
    loans: LoanRow[];
    adjustments: AdjustmentRow[];
    employees: EmployeeOption[];
    canManage: boolean;
}) {
    const [tab, setTab] = useState<'periods' | 'loans' | 'adjustments' | 'parameters'>('periods');
    const [periodModal, setPeriodModal] = useState(false);
    const [loanModal, setLoanModal] = useState(false);
    const [adjModal, setAdjModal] = useState(false);
    const [paramModal, setParamModal] = useState(false);

    const periodForm = useForm({
        period_month: '2026-12',
        include_thr: false,
        notes: '',
    });

    const loanForm = useForm({
        employee_id: employees[0]?.id ? String(employees[0].id) : '',
        loan_number: '',
        principal_idr: '1000000',
        installment_idr: '250000',
        start_period: '2026-12',
        notes: '',
    });

    const adjForm = useForm({
        employee_id: employees[0]?.id ? String(employees[0].id) : '',
        reference_period_month: '2026-11',
        target_period_month: '2026-12',
        type: 'tambah' as 'tambah' | 'kurang',
        amount_idr: '',
        reason: '',
    });

    const paramForm = useForm({
        key: '',
        value: '',
        value_type: 'integer' as 'integer' | 'decimal' | 'string',
        effective_date: '2027-01-01',
        source: '',
        description: '',
    });

    const tabs = [
        { id: 'periods' as const, label: 'Periode Payroll', icon: Banknote, count: periods.total },
        { id: 'loans' as const, label: 'Kasbon & Pinjaman', icon: Wallet, count: loans.length },
        { id: 'adjustments' as const, label: 'Penyesuaian', icon: AlertCircle, count: adjustments.length },
        { id: 'parameters' as const, label: 'Parameter & PTKP', icon: Settings2, count: parameters.length },
    ];

    return (
        <AppLayout
            title="Payroll & Penggajian"
            subtitle="Pengelolaan periode gaji bulanan, kasbon, penyesuaian terkunci, serta parameter tarif bertanggal."
            actions={
                canManage ? (
                    <Button onClick={() => setPeriodModal(true)} size="sm">
                        <Plus className="h-4 w-4" />
                        <span>Periode Baru</span>
                    </Button>
                ) : undefined
            }
        >
            {/* Tabs */}
            <div className="mb-5 flex flex-wrap gap-2 border-b border-slate-200 pb-3">
                {tabs.map((t) => {
                    const Icon = t.icon;
                    const active = tab === t.id;
                    return (
                        <button
                            key={t.id}
                            type="button"
                            onClick={() => setTab(t.id)}
                            className={`inline-flex items-center gap-2 rounded-lg px-3.5 py-2 text-[13px] font-medium transition-colors ${
                                active
                                    ? 'bg-[#0f2d3e] text-white'
                                    : 'bg-white text-slate-600 ring-1 ring-slate-200 hover:bg-slate-50'
                            }`}
                        >
                            <Icon className="h-4 w-4" />
                            <span>{t.label}</span>
                            <span
                                className={`rounded-full px-1.5 py-0.5 text-[11px] tabular-nums ${
                                    active ? 'bg-white/20 text-white' : 'bg-slate-100 text-slate-600'
                                }`}
                            >
                                {t.count}
                            </span>
                        </button>
                    );
                })}
            </div>

            {/* Tab: Periode Payroll */}
            {tab === 'periods' && (
                <Card>
                    <CardHeader
                        title="Daftar Periode Payroll"
                        description="Siklus gaji 1 s/d akhir bulan dengan tanggal bayar setiap tanggal 25. Periode terkunci bersifat permanen."
                    />
                    {periods.data.length === 0 ? (
                        <EmptyState
                            icon={Calendar}
                            title="Belum ada periode payroll"
                            description="Buat periode payroll baru untuk mulai menghitung gaji, lembur, BPJS, dan PPh 21."
                            action={
                                canManage ? (
                                    <Button onClick={() => setPeriodModal(true)} size="sm">
                                        <Plus className="h-4 w-4" />
                                        Buat Periode
                                    </Button>
                                ) : undefined
                            }
                        />
                    ) : (
                        <>
                            <div className="overflow-x-auto">
                                <table className="w-full min-w-[780px] text-left text-[13.5px]">
                                    <thead className="border-b border-slate-100 bg-slate-50/70 text-[12px] font-semibold tracking-wide text-slate-500 uppercase">
                                        <tr>
                                            <th className="px-5 py-3">Periode</th>
                                            <th className="px-4 py-3">Rentang / Tgl Bayar</th>
                                            <th className="px-4 py-3">Status</th>
                                            <th className="px-4 py-3 text-right">Karyawan</th>
                                            <th className="px-4 py-3 text-right">Total Bruto</th>
                                            <th className="px-4 py-3 text-right">Gaji Bersih</th>
                                            <th className="px-5 py-3 text-right">Aksi</th>
                                        </tr>
                                    </thead>
                                    <tbody className="divide-y divide-slate-100">
                                        {periods.data.map((p) => (
                                            <tr key={p.id} className="hover:bg-slate-50/60">
                                                <td className="px-5 py-3.5">
                                                    <p className="font-semibold text-slate-900">
                                                        {formatPeriodId(p.period_month)}
                                                    </p>
                                                    <div className="mt-0.5 flex items-center gap-1.5">
                                                        <span className="font-mono text-[11.5px] text-slate-500">
                                                            {p.period_month}
                                                        </span>
                                                        {p.include_thr && <Badge tone="warning">+ THR</Badge>}
                                                    </div>
                                                </td>
                                                <td className="px-4 py-3.5 text-[12.5px] text-slate-600">
                                                    <div>
                                                        {formatDateId(p.start_date)} – {formatDateId(p.end_date)}
                                                    </div>
                                                    <div className="text-slate-400">
                                                        Bayar: {formatDateId(p.pay_date)}
                                                    </div>
                                                </td>
                                                <td className="px-4 py-3.5">
                                                    <Badge tone={periodStatusTone(p.status)}>
                                                        {periodStatusLabel(p.status)}
                                                    </Badge>
                                                </td>
                                                <td className="px-4 py-3.5 text-right tabular-nums text-slate-700">
                                                    {p.items_count}
                                                </td>
                                                <td className="px-4 py-3.5 text-right tabular-nums text-slate-700">
                                                    {formatRupiah(p.total_gross_idr)}
                                                </td>
                                                <td className="px-4 py-3.5 text-right font-semibold tabular-nums text-slate-900">
                                                    {formatRupiah(p.total_net_pay_idr)}
                                                </td>
                                                <td className="px-5 py-3.5 text-right">
                                                    <Link
                                                        href={route('payroll.show', p.id)}
                                                        className="inline-flex items-center gap-1 rounded-lg border border-slate-200 bg-white px-3 py-1.5 text-[12.5px] font-medium text-[#0f2d3e] hover:bg-slate-50"
                                                    >
                                                        <span>Detail</span>
                                                        <ArrowRight className="h-3.5 w-3.5" />
                                                    </Link>
                                                </td>
                                            </tr>
                                        ))}
                                    </tbody>
                                </table>
                            </div>
                            <Pagination
                                links={periods.links}
                                from={periods.from}
                                to={periods.to}
                                total={periods.total}
                            />
                        </>
                    )}
                </Card>
            )}

            {/* Tab: Kasbon & Pinjaman */}
            {tab === 'loans' && (
                <Card>
                    <CardHeader
                        title="Kasbon & Pinjaman Karyawan"
                        description="Cicilan otomatis dipotong saat periode dikunci dan dibatasi maksimal sebesar sisa saldo pinjaman."
                        action={
                            canManage ? (
                                <Button size="sm" onClick={() => setLoanModal(true)}>
                                    <Plus className="h-4 w-4" />
                                    Catat Kasbon
                                </Button>
                            ) : undefined
                        }
                    />
                    {loans.length === 0 ? (
                        <EmptyState
                            icon={Wallet}
                            title="Belum ada catatan kasbon"
                            description="Catat pinjaman karyawan untuk pemotongan cicilan otomatis di payroll."
                        />
                    ) : (
                        <div className="overflow-x-auto">
                            <table className="w-full min-w-[720px] text-left text-[13.5px]">
                                <thead className="border-b border-slate-100 bg-slate-50/70 text-[12px] font-semibold tracking-wide text-slate-500 uppercase">
                                    <tr>
                                        <th className="px-5 py-3">Nomor</th>
                                        <th className="px-4 py-3">Karyawan</th>
                                        <th className="px-4 py-3 text-right">Pokok</th>
                                        <th className="px-4 py-3 text-right">Cicilan/Bln</th>
                                        <th className="px-4 py-3 text-right">Sisa Saldo</th>
                                        <th className="px-4 py-3">Mulai</th>
                                        <th className="px-5 py-3">Status</th>
                                    </tr>
                                </thead>
                                <tbody className="divide-y divide-slate-100">
                                    {loans.map((l) => (
                                        <tr key={l.id} className="hover:bg-slate-50/60">
                                            <td className="px-5 py-3 font-mono text-[12.5px] font-medium text-slate-800">
                                                {l.loan_number}
                                            </td>
                                            <td className="px-4 py-3">
                                                <div className="font-medium text-slate-900">
                                                    {l.employee?.full_name}
                                                </div>
                                                <div className="font-mono text-[11.5px] text-slate-500">
                                                    {l.employee?.employee_number}
                                                </div>
                                            </td>
                                            <td className="px-4 py-3 text-right tabular-nums">
                                                {formatRupiah(l.principal_idr)}
                                            </td>
                                            <td className="px-4 py-3 text-right tabular-nums">
                                                {formatRupiah(l.installment_idr)}
                                            </td>
                                            <td className="px-4 py-3 text-right font-semibold tabular-nums text-slate-900">
                                                {formatRupiah(l.remaining_balance_idr)}
                                            </td>
                                            <td className="px-4 py-3 font-mono text-[12.5px] text-slate-600">
                                                {l.start_period}
                                            </td>
                                            <td className="px-5 py-3">
                                                <Badge tone={l.status === 'lunas' ? 'success' : 'warning'}>
                                                    {l.status === 'lunas' ? 'Lunas' : 'Aktif'}
                                                </Badge>
                                            </td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                    )}
                </Card>
            )}

            {/* Tab: Penyesuaian */}
            {tab === 'adjustments' && (
                <Card>
                    <CardHeader
                        title="Penyesuaian Payroll (Koreksi Periode Terkunci)"
                        description="Payroll yang sudah dikunci tidak pernah diubah langsung. Seluruh koreksi dicatat di sini dan diterapkan pada periode berikutnya."
                        action={
                            canManage ? (
                                <Button size="sm" onClick={() => setAdjModal(true)}>
                                    <Plus className="h-4 w-4" />
                                    Tambah Penyesuaian
                                </Button>
                            ) : undefined
                        }
                    />
                    {adjustments.length === 0 ? (
                        <EmptyState
                            icon={AlertCircle}
                            title="Belum ada transaksi penyesuaian"
                            description="Gunakan fitur ini bila terdapat selisih pada periode payroll yang sudah terkunci."
                        />
                    ) : (
                        <div className="overflow-x-auto">
                            <table className="w-full min-w-[720px] text-left text-[13.5px]">
                                <thead className="border-b border-slate-100 bg-slate-50/70 text-[12px] font-semibold tracking-wide text-slate-500 uppercase">
                                    <tr>
                                        <th className="px-5 py-3">Karyawan</th>
                                        <th className="px-4 py-3">Referensi → Target</th>
                                        <th className="px-4 py-3">Jenis</th>
                                        <th className="px-4 py-3 text-right">Nominal</th>
                                        <th className="px-4 py-3">Alasan</th>
                                        <th className="px-5 py-3">Status</th>
                                    </tr>
                                </thead>
                                <tbody className="divide-y divide-slate-100">
                                    {adjustments.map((a) => (
                                        <tr key={a.id} className="hover:bg-slate-50/60">
                                            <td className="px-5 py-3 font-medium text-slate-900">
                                                {a.employee?.full_name}
                                                <div className="font-mono text-[11.5px] font-normal text-slate-500">
                                                    {a.employee?.employee_number}
                                                </div>
                                            </td>
                                            <td className="px-4 py-3 font-mono text-[12.5px] text-slate-600">
                                                {a.reference_period_month} → {a.target_period_month}
                                            </td>
                                            <td className="px-4 py-3">
                                                <Badge tone={a.type === 'tambah' ? 'success' : 'danger'}>
                                                    {a.type === 'tambah' ? 'Penambah' : 'Pengurang'}
                                                </Badge>
                                            </td>
                                            <td className="px-4 py-3 text-right font-semibold tabular-nums">
                                                {a.type === 'tambah' ? '+' : '-'} {formatRupiah(a.amount_idr)}
                                            </td>
                                            <td className="px-4 py-3 text-[13px] text-slate-600">{a.reason}</td>
                                            <td className="px-5 py-3">
                                                <Badge tone={a.is_applied ? 'success' : 'warning'}>
                                                    {a.is_applied ? 'Diterapkan' : 'Menunggu'}
                                                </Badge>
                                            </td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                    )}
                </Card>
            )}

            {/* Tab: Parameter Bertanggal & PTKP */}
            {tab === 'parameters' && (
                <div className="space-y-5">
                    <Card>
                        <CardHeader
                            title="Parameter Tarif & Batas Upah Bertanggal"
                            description="Seluruh tarif BPJS, batas upah, pembagi lembur/prorata, dan denda dibaca dari tabel ini berdasarkan tanggal berlaku (tidak hardcoded)."
                            action={
                                canManage ? (
                                    <Button size="sm" onClick={() => setParamModal(true)}>
                                        <Plus className="h-4 w-4" />
                                        Tambah / Perbarui Parameter
                                    </Button>
                                ) : undefined
                            }
                        />
                        <div className="overflow-x-auto">
                            <table className="w-full min-w-[740px] text-left text-[13px]">
                                <thead className="border-b border-slate-100 bg-slate-50/70 text-[11.5px] font-semibold tracking-wide text-slate-500 uppercase">
                                    <tr>
                                        <th className="px-5 py-3">Kunci Parameter</th>
                                        <th className="px-4 py-3">Nilai</th>
                                        <th className="px-4 py-3">Berlaku Mulai</th>
                                        <th className="px-4 py-3">Sumber / Regulasi</th>
                                        <th className="px-5 py-3">Keterangan</th>
                                    </tr>
                                </thead>
                                <tbody className="divide-y divide-slate-100">
                                    {parameters.map((param) => (
                                        <tr key={param.id} className="hover:bg-slate-50/60">
                                            <td className="px-5 py-2.5 font-mono text-[12px] font-medium text-slate-800">
                                                {param.key}
                                            </td>
                                            <td className="px-4 py-2.5 font-semibold tabular-nums text-[#0f2d3e]">
                                                {param.value}
                                            </td>
                                            <td className="px-4 py-2.5 font-mono text-[12px] text-slate-600">
                                                {formatDateId(param.effective_date)}
                                            </td>
                                            <td className="px-4 py-2.5 text-slate-600">{param.source || '—'}</td>
                                            <td className="px-5 py-2.5 text-slate-500">{param.description || '—'}</td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                    </Card>

                    <Card>
                        <CardHeader
                            title="Tabel PTKP & Kategori TER (PP 58/2023)"
                            description="Pemetaan status PTKP ke kategori Tarif Efektif Rata-Rata bulanan (A, B, C) dan nilai PTKP tahunan untuk perhitungan Pasal 17."
                        />
                        <div className="overflow-x-auto">
                            <table className="w-full min-w-[520px] text-left text-[13px]">
                                <thead className="border-b border-slate-100 bg-slate-50/70 text-[11.5px] font-semibold tracking-wide text-slate-500 uppercase">
                                    <tr>
                                        <th className="px-5 py-3">Status PTKP</th>
                                        <th className="px-4 py-3">Kategori TER</th>
                                        <th className="px-4 py-3 text-right">PTKP Tahunan</th>
                                        <th className="px-5 py-3">Berlaku Mulai</th>
                                    </tr>
                                </thead>
                                <tbody className="divide-y divide-slate-100">
                                    {ptkpRates.map((row) => (
                                        <tr key={row.id} className="hover:bg-slate-50/60">
                                            <td className="px-5 py-2.5 font-mono font-semibold text-slate-800">
                                                {row.status}
                                            </td>
                                            <td className="px-4 py-2.5">
                                                <Badge tone="info">TER {row.ter_category}</Badge>
                                            </td>
                                            <td className="px-4 py-2.5 text-right font-medium tabular-nums">
                                                {formatRupiah(row.annual_amount_idr)}
                                            </td>
                                            <td className="px-5 py-2.5 text-slate-600">
                                                {formatDateId(row.effective_date)}
                                            </td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                    </Card>
                </div>
            )}

            {/* Modal: Buat Periode */}
            <Modal
                open={periodModal}
                onClose={() => setPeriodModal(false)}
                title="Buat Periode Payroll Baru"
                description="Periode otomatis memakai rentang tanggal 1 s/d akhir bulan dengan tanggal bayar 25."
            >
                <form
                    onSubmit={(e) => {
                        e.preventDefault();
                        periodForm.post(route('payroll.store'), {
                            onSuccess: () => setPeriodModal(false),
                        });
                    }}
                    className="space-y-4"
                >
                    <Field label="Bulan Periode (YYYY-MM)" error={periodForm.errors.period_month} required>
                        <input
                            type="month"
                            className={inputClass}
                            value={periodForm.data.period_month}
                            onChange={(e) => periodForm.setData('period_month', e.target.value)}
                            required
                        />
                    </Field>
                    <label className="flex items-center gap-2.5 text-[13.5px] text-slate-700">
                        <input
                            type="checkbox"
                            className="h-4 w-4 rounded border-slate-300 text-[#0d9488] focus:ring-[#0d9488]"
                            checked={periodForm.data.include_thr}
                            onChange={(e) => periodForm.setData('include_thr', e.target.checked)}
                        />
                        <span>Sertakan perhitungan THR prorata pada periode ini</span>
                    </label>
                    <Field label="Catatan" error={periodForm.errors.notes}>
                        <textarea
                            rows={2}
                            className={inputClass}
                            value={periodForm.data.notes}
                            onChange={(e) => periodForm.setData('notes', e.target.value)}
                            placeholder="Opsional, mis. payroll akhir tahun & rekalkulasi PPh 21"
                        />
                    </Field>
                    <div className="flex justify-end gap-2 pt-2">
                        <Button variant="secondary" onClick={() => setPeriodModal(false)}>
                            Batal
                        </Button>
                        <Button type="submit" disabled={periodForm.processing}>
                            Simpan &amp; Buka Periode
                        </Button>
                    </div>
                </form>
            </Modal>

            {/* Modal: Kasbon */}
            <Modal
                open={loanModal}
                onClose={() => setLoanModal(false)}
                title="Catat Kasbon / Pinjaman Karyawan"
            >
                <form
                    onSubmit={(e) => {
                        e.preventDefault();
                        loanForm.post(route('payroll.loans.store'), {
                            onSuccess: () => {
                                loanForm.reset();
                                setLoanModal(false);
                            },
                        });
                    }}
                    className="space-y-4"
                >
                    <Field label="Karyawan" error={loanForm.errors.employee_id} required>
                        <select
                            className={inputClass}
                            value={loanForm.data.employee_id}
                            onChange={(e) => loanForm.setData('employee_id', e.target.value)}
                            required
                        >
                            {employees.map((emp) => (
                                <option key={emp.id} value={emp.id}>
                                    {emp.employee_number} — {emp.full_name}
                                </option>
                            ))}
                        </select>
                    </Field>
                    <Field label="Nomor Kasbon" error={loanForm.errors.loan_number} required>
                        <input
                            type="text"
                            className={inputClass}
                            value={loanForm.data.loan_number}
                            onChange={(e) => loanForm.setData('loan_number', e.target.value)}
                            placeholder="Mis. KSB-2026-002"
                            required
                        />
                    </Field>
                    <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
                        <Field label="Nominal Pokok (Rp)" error={loanForm.errors.principal_idr} required>
                            <input
                                type="number"
                                min={10000}
                                className={inputClass}
                                value={loanForm.data.principal_idr}
                                onChange={(e) => loanForm.setData('principal_idr', e.target.value)}
                                required
                            />
                        </Field>
                        <Field label="Cicilan / Bulan (Rp)" error={loanForm.errors.installment_idr} required>
                            <input
                                type="number"
                                min={10000}
                                className={inputClass}
                                value={loanForm.data.installment_idr}
                                onChange={(e) => loanForm.setData('installment_idr', e.target.value)}
                                required
                            />
                        </Field>
                    </div>
                    <Field label="Mulai Potong Periode (YYYY-MM)" error={loanForm.errors.start_period} required>
                        <input
                            type="month"
                            className={inputClass}
                            value={loanForm.data.start_period}
                            onChange={(e) => loanForm.setData('start_period', e.target.value)}
                            required
                        />
                    </Field>
                    <Field label="Catatan" error={loanForm.errors.notes}>
                        <input
                            type="text"
                            className={inputClass}
                            value={loanForm.data.notes}
                            onChange={(e) => loanForm.setData('notes', e.target.value)}
                        />
                    </Field>
                    <div className="flex justify-end gap-2 pt-2">
                        <Button variant="secondary" onClick={() => setLoanModal(false)}>
                            Batal
                        </Button>
                        <Button type="submit" disabled={loanForm.processing}>
                            Simpan Kasbon
                        </Button>
                    </div>
                </form>
            </Modal>

            {/* Modal: Penyesuaian */}
            <Modal
                open={adjModal}
                onClose={() => setAdjModal(false)}
                title="Tambah Penyesuaian Payroll"
                description="Gunakan transaksi penyesuaian untuk mengoreksi selisih dari periode yang sudah dikunci."
            >
                <form
                    onSubmit={(e) => {
                        e.preventDefault();
                        adjForm.post(route('payroll.adjustments.store'), {
                            onSuccess: () => {
                                adjForm.reset();
                                setAdjModal(false);
                            },
                        });
                    }}
                    className="space-y-4"
                >
                    <Field label="Karyawan" error={adjForm.errors.employee_id} required>
                        <select
                            className={inputClass}
                            value={adjForm.data.employee_id}
                            onChange={(e) => adjForm.setData('employee_id', e.target.value)}
                            required
                        >
                            {employees.map((emp) => (
                                <option key={emp.id} value={emp.id}>
                                    {emp.employee_number} — {emp.full_name}
                                </option>
                            ))}
                        </select>
                    </Field>
                    <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
                        <Field label="Periode Referensi" error={adjForm.errors.reference_period_month} required>
                            <input
                                type="month"
                                className={inputClass}
                                value={adjForm.data.reference_period_month}
                                onChange={(e) => adjForm.setData('reference_period_month', e.target.value)}
                                required
                            />
                        </Field>
                        <Field label="Periode Target Penerapan" error={adjForm.errors.target_period_month} required>
                            <input
                                type="month"
                                className={inputClass}
                                value={adjForm.data.target_period_month}
                                onChange={(e) => adjForm.setData('target_period_month', e.target.value)}
                                required
                            />
                        </Field>
                    </div>
                    <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
                        <Field label="Jenis" error={adjForm.errors.type} required>
                            <select
                                className={inputClass}
                                value={adjForm.data.type}
                                onChange={(e) => adjForm.setData('type', e.target.value as 'tambah' | 'kurang')}
                            >
                                <option value="tambah">Penambah (+)</option>
                                <option value="kurang">Pengurang (-)</option>
                            </select>
                        </Field>
                        <Field label="Nominal (Rp)" error={adjForm.errors.amount_idr} required>
                            <input
                                type="number"
                                min={1}
                                className={inputClass}
                                value={adjForm.data.amount_idr}
                                onChange={(e) => adjForm.setData('amount_idr', e.target.value)}
                                required
                            />
                        </Field>
                    </div>
                    <Field label="Alasan Penyesuaian" error={adjForm.errors.reason} required>
                        <textarea
                            rows={2}
                            className={inputClass}
                            value={adjForm.data.reason}
                            onChange={(e) => adjForm.setData('reason', e.target.value)}
                            placeholder="Jelaskan dasar koreksi untuk jejak audit..."
                            required
                        />
                    </Field>
                    <div className="flex justify-end gap-2 pt-2">
                        <Button variant="secondary" onClick={() => setAdjModal(false)}>
                            Batal
                        </Button>
                        <Button type="submit" disabled={adjForm.processing}>
                            Simpan Penyesuaian
                        </Button>
                    </div>
                </form>
            </Modal>

            {/* Modal: Parameter */}
            <Modal
                open={paramModal}
                onClose={() => setParamModal(false)}
                title="Tambah / Perbarui Parameter Bertanggal"
                description="Hanya Finance dan Super Admin yang dapat mengubah parameter regulasi."
            >
                <form
                    onSubmit={(e) => {
                        e.preventDefault();
                        paramForm.post(route('payroll.parameters.store'), {
                            onSuccess: () => {
                                paramForm.reset();
                                setParamModal(false);
                            },
                        });
                    }}
                    className="space-y-4"
                >
                    <Field label="Kunci Parameter" error={paramForm.errors.key} required>
                        <input
                            type="text"
                            className={inputClass}
                            value={paramForm.data.key}
                            onChange={(e) => paramForm.setData('key', e.target.value)}
                            placeholder="Mis. bpjs_jp_salary_cap_idr"
                            required
                        />
                    </Field>
                    <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
                        <Field label="Nilai" error={paramForm.errors.value} required>
                            <input
                                type="text"
                                className={inputClass}
                                value={paramForm.data.value}
                                onChange={(e) => paramForm.setData('value', e.target.value)}
                                required
                            />
                        </Field>
                        <Field label="Tipe Nilai" error={paramForm.errors.value_type} required>
                            <select
                                className={inputClass}
                                value={paramForm.data.value_type}
                                onChange={(e) =>
                                    paramForm.setData('value_type', e.target.value as 'integer' | 'decimal' | 'string')
                                }
                            >
                                <option value="integer">Integer (Rupiah/Hari)</option>
                                <option value="decimal">Desimal (%)</option>
                                <option value="string">Teks</option>
                            </select>
                        </Field>
                    </div>
                    <Field label="Berlaku Mulai" error={paramForm.errors.effective_date} required>
                        <input
                            type="date"
                            className={inputClass}
                            value={paramForm.data.effective_date}
                            onChange={(e) => paramForm.setData('effective_date', e.target.value)}
                            required
                        />
                    </Field>
                    <Field label="Sumber / Dasar Regulasi" error={paramForm.errors.source}>
                        <input
                            type="text"
                            className={inputClass}
                            value={paramForm.data.source}
                            onChange={(e) => paramForm.setData('source', e.target.value)}
                            placeholder="Mis. PP 58/2023 / SE BPJS"
                        />
                    </Field>
                    <Field label="Keterangan" error={paramForm.errors.description}>
                        <input
                            type="text"
                            className={inputClass}
                            value={paramForm.data.description}
                            onChange={(e) => paramForm.setData('description', e.target.value)}
                        />
                    </Field>
                    <div className="flex justify-end gap-2 pt-2">
                        <Button variant="secondary" onClick={() => setParamModal(false)}>
                            Batal
                        </Button>
                        <Button type="submit" disabled={paramForm.processing}>
                            Simpan Parameter
                        </Button>
                    </div>
                </form>
            </Modal>
        </AppLayout>
    );
}
