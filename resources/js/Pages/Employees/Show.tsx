import React, { useMemo, useState } from 'react';
import { Link, router, useForm, usePage } from '@inertiajs/react';
import {
    ArrowLeft,
    ArrowRightLeft,
    Building2,
    FileText,
    Lock,
    MapPin,
    Pencil,
    Plus,
    Trash2,
} from 'lucide-react';
import AppLayout from '@/Layouts/AppLayout';
import {
    Badge,
    Button,
    Card,
    CardHeader,
    Field,
    Modal,
    inputClass,
} from '@/Components/UI';
import { employeeStatusTone, formatDateId } from '@/lib/format';
import type { ContractRecord, Employee, PlacementSummary, SelectOption, SharedProps } from '@/types';
import { confirmDelete } from '@/lib/swal';

interface PlacementOptions {
    offices: Array<{ id: number; code: string; name: string }>;
    regions: Array<{ id: number; office_id: number; code: string; name: string }>;
    sites: Array<{ id: number; region_id: number; code: string; name: string }>;
    departments: Array<{ id: number; code: string; name: string }>;
    positions: Array<{ id: number; department_id: number | null; code: string; name: string }>;
    supervisors: Array<{ id: number; employee_number: string; full_name: string }>;
    contract_types: SelectOption[];
    change_types: SelectOption[];
}

export default function EmployeeShow({
    employee,
    placements,
    contracts,
    placementOptions,
    isOwnProfile,
}: {
    employee: Employee;
    placements: PlacementSummary[];
    contracts: ContractRecord[];
    placementOptions: PlacementOptions | null;
    isOwnProfile: boolean;
}) {
    const user = usePage<SharedProps>().props.auth.user;
    const canManage = user?.permissions.can_manage_employees && placementOptions !== null;
    const [mutateOpen, setMutateOpen] = useState(false);
    const [contractOpen, setContractOpen] = useState(false);

    const mutateForm = useForm({
        office_id: employee.active_placement?.office_id ? String(employee.active_placement.office_id) : '',
        region_id: employee.active_placement?.region_id ? String(employee.active_placement.region_id) : '',
        site_id: employee.active_placement?.site_id ? String(employee.active_placement.site_id) : '',
        department_id: String(employee.department_id),
        position_id: String(employee.position_id),
        direct_supervisor_id: employee.direct_supervisor_id ? String(employee.direct_supervisor_id) : '',
        start_date: new Date().toISOString().slice(0, 10),
        change_type: employee.active_placement ? 'mutasi' : 'awal',
        reason: '',
    });

    const contractForm = useForm({
        contract_type: employee.contract_type,
        contract_number: '',
        start_date: new Date().toISOString().slice(0, 10),
        end_date: '',
        notes: '',
    });

    const filteredRegions = useMemo(() => {
        if (!placementOptions) return [];
        return placementOptions.regions.filter((r) => String(r.office_id) === mutateForm.data.office_id);
    }, [mutateForm.data.office_id, placementOptions]);

    const filteredSites = useMemo(() => {
        if (!placementOptions) return [];
        return placementOptions.sites.filter((s) => String(s.region_id) === mutateForm.data.region_id);
    }, [mutateForm.data.region_id, placementOptions]);

    const submitMutate = (e: React.FormEvent) => {
        e.preventDefault();
        mutateForm.post(route('employees.mutate', employee.id), {
            onSuccess: () => {
                setMutateOpen(false);
                mutateForm.reset('reason');
            },
        });
    };

    const submitContract = (e: React.FormEvent) => {
        e.preventDefault();
        contractForm.post(route('employees.contracts.store', employee.id), {
            onSuccess: () => {
                setContractOpen(false);
                contractForm.reset('contract_number', 'notes');
            },
        });
    };

    const handleDeactivate = async () => {
        const ok = await confirmDelete({
            itemName: employee.full_name,
            actionLabel: 'Nonaktifkan karyawan',
            text: 'Riwayat penempatan, kontrak, absensi, dan payroll karyawan ini tetap disimpan secara utuh.',
            confirmText: 'Ya, Nonaktifkan',
        });
        if (ok) {
            router.delete(route('employees.destroy', employee.id));
        }
    };

    return (
        <AppLayout
            title={isOwnProfile && user?.role === 'teknisi_cam_gps' ? 'Profil Saya' : employee.full_name}
            subtitle={`${employee.employee_number} · ${employee.position?.name ?? '—'}`}
            actions={
                <div className="flex items-center gap-2">
                    {user?.role !== 'teknisi_cam_gps' && (
                        <Link href={route('employees.index')}>
                            <Button variant="secondary" size="sm">
                                <ArrowLeft className="h-4 w-4" />
                                Daftar
                            </Button>
                        </Link>
                    )}
                    {(canManage || isOwnProfile) && (
                        <a
                            href={route('employees.certificate.pdf', employee.id)}
                            className="inline-flex items-center gap-1.5 rounded-lg border border-slate-300 bg-white px-3 py-1.5 text-[12.5px] font-medium text-slate-700 hover:bg-slate-50"
                        >
                            <FileText className="h-3.5 w-3.5" />
                            <span className="hidden sm:inline">Surat Kerja PDF</span>
                            <span className="sm:hidden">Surat</span>
                        </a>
                    )}
                    {canManage && (
                        <Link href={route('employees.edit', employee.id)}>
                            <Button size="sm">
                                <Pencil className="h-3.5 w-3.5" />
                                Ubah Data
                            </Button>
                        </Link>
                    )}
                </div>
            }
        >
            <div className="space-y-6">
                {/* Summary Header */}
                <Card className="overflow-hidden">
                    <div className="flex flex-col gap-4 bg-[#0f2d3e] px-5 py-6 text-white sm:flex-row sm:items-center sm:justify-between sm:px-6">
                        <div>
                            <div className="flex flex-wrap items-center gap-2">
                                <span className="font-mono text-[12px] text-teal-300">
                                    {employee.employee_number}
                                </span>
                                <Badge tone={employeeStatusTone(employee.status)}>
                                    {employee.status_label}
                                </Badge>
                                <Badge tone="brand" className="bg-white/15 text-white ring-white/25">
                                    {employee.contract_type}
                                </Badge>
                            </div>
                            <h2 className="mt-2 text-[22px] font-bold tracking-tight">{employee.full_name}</h2>
                            <p className="mt-0.5 text-[13.5px] text-slate-300">
                                {employee.position?.name ?? '—'} · {employee.department?.name ?? '—'}
                            </p>
                        </div>

                        {canManage && (
                            <div className="flex flex-wrap gap-2">
                                <Button
                                    variant="secondary"
                                    size="sm"
                                    onClick={() => setMutateOpen(true)}
                                >
                                    <ArrowRightLeft className="h-3.5 w-3.5" />
                                    {employee.active_placement ? 'Mutasi Penempatan' : 'Atur Penempatan'}
                                </Button>
                                <Button
                                    variant="danger"
                                    size="sm"
                                    onClick={handleDeactivate}
                                >
                                    <Trash2 className="h-3.5 w-3.5" />
                                    Nonaktifkan
                                </Button>
                            </div>
                        )}
                    </div>

                    <div className="grid grid-cols-1 gap-5 p-5 sm:grid-cols-2 lg:grid-cols-4 sm:p-6">
                        <InfoItem label="Kantor & Wilayah">
                            {employee.active_placement ? (
                                <>
                                    <p className="font-semibold text-slate-900">
                                        {employee.active_placement.office_name}
                                    </p>
                                    <p className="text-[12.5px] text-slate-500">
                                        {employee.active_placement.region_name}
                                    </p>
                                </>
                            ) : (
                                <Badge tone="danger">Belum ditempatkan</Badge>
                            )}
                        </InfoItem>

                        <InfoItem label="Site / Lokasi Aktif">
                            {employee.active_placement ? (
                                <>
                                    <p className="flex items-center gap-1 font-semibold text-slate-900">
                                        <MapPin className="h-3.5 w-3.5 text-[#0d9488]" />
                                        {employee.active_placement.site_name ?? 'Langsung di Kantor Pusat'}
                                    </p>
                                    <p className="text-[12.5px] text-slate-500">
                                        Sejak {formatDateId(employee.active_placement.start_date)}
                                    </p>
                                </>
                            ) : (
                                '—'
                            )}
                        </InfoItem>

                        <InfoItem label="Masa Kontrak">
                            <p className="font-semibold text-slate-900">{employee.contract_type}</p>
                            <p className="text-[12.5px] text-slate-500 tabular-nums">
                                {formatDateId(employee.contract_start_date)} –{' '}
                                {employee.contract_end_date ? formatDateId(employee.contract_end_date) : 'Tetap'}
                            </p>
                        </InfoItem>

                        <InfoItem label="Atasan Langsung">
                            <p className="font-semibold text-slate-900">
                                {employee.direct_supervisor?.full_name ?? '—'}
                            </p>
                            {employee.direct_supervisor && (
                                <p className="font-mono text-[12px] text-slate-500">
                                    {employee.direct_supervisor.employee_number}
                                </p>
                            )}
                        </InfoItem>
                    </div>
                </Card>

                {/* Two-column Info */}
                <div className="grid grid-cols-1 gap-6 lg:grid-cols-2">
                    <Card>
                        <CardHeader title="Informasi Kontak &amp; Pribadi" />
                        <dl className="divide-y divide-slate-100 px-5 text-[13.5px]">
                            <DetailRow label="Email" value={employee.email} />
                            <DetailRow label="Nomor HP" value={employee.phone} />
                            <DetailRow label="Tanggal Lahir" value={formatDateId(employee.birth_date)} />
                            <DetailRow label="Tanggal Bergabung" value={formatDateId(employee.join_date)} />
                            <DetailRow label="Alamat" value={employee.address} />
                        </dl>
                    </Card>

                    <Card>
                        <CardHeader
                            title="Data Sensitif"
                            description={
                                employee.sensitive_visible
                                    ? 'Ditampilkan penuh khusus untuk Super Admin & HR. Akses ini tercatat di audit log.'
                                    : 'Tersamar otomatis. Hanya Super Admin & HR yang dapat melihat nilai lengkap.'
                            }
                            action={
                                <Badge tone={employee.sensitive_visible ? 'warning' : 'neutral'}>
                                    <Lock className="h-3 w-3" />
                                    {employee.sensitive_visible ? 'Akses Penuh' : 'Tersamar'}
                                </Badge>
                            }
                        />
                        <dl className="divide-y divide-slate-100 px-5 text-[13.5px]">
                            <DetailRow label="NIK KTP" value={employee.nik_ktp} mono />
                            <DetailRow label="NPWP" value={employee.npwp} mono />
                            <DetailRow label="Nomor BPJS" value={employee.bpjs_number} mono />
                            <DetailRow label="Bank" value={employee.bank_name} />
                            <DetailRow label="Atas Nama Rekening" value={employee.bank_account_name} />
                            <DetailRow label="Nomor Rekening" value={employee.bank_account_number} mono />
                        </dl>
                    </Card>
                </div>

                {/* Placement History */}
                <Card>
                    <CardHeader
                        title="Riwayat Penempatan &amp; Mutasi"
                        description="Seluruh perubahan penempatan tersimpan kronologis — riwayat lama tidak pernah ditimpa."
                        action={
                            canManage ? (
                                <Button size="sm" variant="secondary" onClick={() => setMutateOpen(true)}>
                                    <ArrowRightLeft className="h-3.5 w-3.5" />
                                    Catat Mutasi
                                </Button>
                            ) : undefined
                        }
                    />
                    {placements.length === 0 ? (
                        <div className="px-5 py-10 text-center text-[13.5px] text-slate-500">
                            Belum ada riwayat penempatan untuk karyawan ini.
                        </div>
                    ) : (
                        <div className="overflow-x-auto">
                            <table className="min-w-full divide-y divide-slate-100 text-[13px]">
                                <thead className="bg-slate-50/70 text-left text-[11.5px] font-semibold tracking-wider text-slate-500 uppercase">
                                    <tr>
                                        <th className="px-5 py-3">Periode</th>
                                        <th className="px-5 py-3">Lokasi (Kantor → Wilayah → Site)</th>
                                        <th className="px-5 py-3">Jabatan &amp; Dept</th>
                                        <th className="px-5 py-3">Jenis</th>
                                        <th className="px-5 py-3">Status</th>
                                    </tr>
                                </thead>
                                <tbody className="divide-y divide-slate-100 bg-white">
                                    {placements.map((p) => (
                                        <tr key={p.id} className={p.is_active ? 'bg-teal-50/30' : undefined}>
                                            <td className="px-5 py-3.5 whitespace-nowrap tabular-nums">
                                                <p className="font-medium text-slate-900">
                                                    {formatDateId(p.start_date)}
                                                </p>
                                                <p className="text-[11.5px] text-slate-500">
                                                    s.d. {p.end_date ? formatDateId(p.end_date) : 'Sekarang'}
                                                </p>
                                            </td>
                                            <td className="px-5 py-3.5">
                                                <p className="font-semibold text-slate-900">
                                                    {p.site_name ?? 'Langsung di Kantor Pusat'}
                                                </p>
                                                <p className="flex items-center gap-1 text-[12px] text-slate-500">
                                                    <Building2 className="h-3 w-3" />
                                                    {p.office_name} → {p.region_name}
                                                </p>
                                                {p.reason && (
                                                    <p className="mt-1 text-[11.5px] text-slate-500 italic">
                                                        &ldquo;{p.reason}&rdquo;
                                                    </p>
                                                )}
                                            </td>
                                            <td className="px-5 py-3.5">
                                                <p className="font-medium text-slate-800">{p.position_name ?? '—'}</p>
                                                <p className="text-[12px] text-slate-500">{p.department_name ?? '—'}</p>
                                            </td>
                                            <td className="px-5 py-3.5 whitespace-nowrap">
                                                <Badge tone="brand">{p.change_type_label ?? p.change_type}</Badge>
                                            </td>
                                            <td className="px-5 py-3.5 whitespace-nowrap">
                                                <Badge tone={p.is_active ? 'success' : 'neutral'}>
                                                    {p.is_active ? 'Aktif' : 'Selesai'}
                                                </Badge>
                                            </td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                    )}
                </Card>

                {/* Contract History */}
                <Card>
                    <CardHeader
                        title="Riwayat Kontrak"
                        description="Perpanjangan atau perubahan PKWT ke PKWTT dicatat sebagai baris baru."
                        action={
                            canManage ? (
                                <Button size="sm" variant="secondary" onClick={() => setContractOpen(true)}>
                                    <Plus className="h-3.5 w-3.5" />
                                    Tambah Kontrak
                                </Button>
                            ) : undefined
                        }
                    />
                    {contracts.length === 0 ? (
                        <div className="px-5 py-8 text-center text-[13.5px] text-slate-500">
                            Belum ada catatan riwayat kontrak.
                        </div>
                    ) : (
                        <div className="overflow-x-auto">
                            <table className="min-w-full divide-y divide-slate-100 text-[13px]">
                                <thead className="bg-slate-50/70 text-left text-[11.5px] font-semibold tracking-wider text-slate-500 uppercase">
                                    <tr>
                                        <th className="px-5 py-3">Jenis</th>
                                        <th className="px-5 py-3">No. Kontrak</th>
                                        <th className="px-5 py-3">Periode Berlaku</th>
                                        <th className="px-5 py-3">Catatan</th>
                                        <th className="px-5 py-3">Status</th>
                                    </tr>
                                </thead>
                                <tbody className="divide-y divide-slate-100 bg-white">
                                    {contracts.map((c) => (
                                        <tr key={c.id} className={c.is_active ? 'bg-teal-50/30' : undefined}>
                                            <td className="px-5 py-3.5 whitespace-nowrap">
                                                <Badge tone={c.contract_type === 'PKWTT' ? 'brand' : 'info'}>
                                                    <FileText className="h-3 w-3" />
                                                    {c.contract_type}
                                                </Badge>
                                            </td>
                                            <td className="px-5 py-3.5 font-mono text-[12px] text-slate-700">
                                                {c.contract_number || '—'}
                                            </td>
                                            <td className="px-5 py-3.5 whitespace-nowrap tabular-nums text-slate-700">
                                                {formatDateId(c.start_date)} –{' '}
                                                {c.end_date ? formatDateId(c.end_date) : 'Tidak terbatas'}
                                            </td>
                                            <td className="px-5 py-3.5 text-slate-600">{c.notes || '—'}</td>
                                            <td className="px-5 py-3.5 whitespace-nowrap">
                                                <Badge tone={c.is_active ? 'success' : 'neutral'}>
                                                    {c.is_active ? 'Aktif' : 'Arsip'}
                                                </Badge>
                                            </td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                    )}
                </Card>
            </div>

            {/* Modal Mutasi Penempatan */}
            {canManage && placementOptions && (
                <Modal
                    open={mutateOpen}
                    onClose={() => setMutateOpen(false)}
                    title={employee.active_placement ? 'Mutasi Penempatan Karyawan' : 'Penempatan Awal Karyawan'}
                    description="Penempatan aktif sebelumnya akan otomatis ditutup dan tetap tersimpan sebagai riwayat."
                    maxWidth="xl"
                >
                    <form onSubmit={submitMutate} className="space-y-4">
                        <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
                            <Field label="Kantor Tujuan" error={mutateForm.errors.office_id} required>
                                <select
                                    value={mutateForm.data.office_id}
                                    onChange={(e) =>
                                        mutateForm.setData((prev) => ({
                                            ...prev,
                                            office_id: e.target.value,
                                            region_id: '',
                                            site_id: '',
                                        }))
                                    }
                                    className={inputClass}
                                >
                                    <option value="">— Pilih Kantor —</option>
                                    {placementOptions.offices.map((o) => (
                                        <option key={o.id} value={o.id}>
                                            {o.name}
                                        </option>
                                    ))}
                                </select>
                            </Field>
                            <Field label="Wilayah Tujuan" error={mutateForm.errors.region_id} required>
                                <select
                                    value={mutateForm.data.region_id}
                                    onChange={(e) =>
                                        mutateForm.setData((prev) => ({
                                            ...prev,
                                            region_id: e.target.value,
                                            site_id: '',
                                        }))
                                    }
                                    disabled={!mutateForm.data.office_id}
                                    className={inputClass}
                                >
                                    <option value="">— Pilih Wilayah —</option>
                                    {filteredRegions.map((r) => (
                                        <option key={r.id} value={r.id}>
                                            {r.name}
                                        </option>
                                    ))}
                                </select>
                            </Field>
                        </div>

                        <Field
                            label="Site Tujuan"
                            error={mutateForm.errors.site_id}
                            hint="Kosongkan apabila bertugas langsung di kantor pusat."
                        >
                            <select
                                value={mutateForm.data.site_id}
                                onChange={(e) => mutateForm.setData('site_id', e.target.value)}
                                disabled={!mutateForm.data.region_id}
                                className={inputClass}
                            >
                                <option value="">— Langsung di Kantor (Tanpa Site) —</option>
                                {filteredSites.map((s) => (
                                    <option key={s.id} value={s.id}>
                                        {s.name}
                                    </option>
                                ))}
                            </select>
                        </Field>

                        <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
                            <Field label="Departemen" error={mutateForm.errors.department_id} required>
                                <select
                                    value={mutateForm.data.department_id}
                                    onChange={(e) => mutateForm.setData('department_id', e.target.value)}
                                    className={inputClass}
                                >
                                    {placementOptions.departments.map((d) => (
                                        <option key={d.id} value={d.id}>
                                            {d.name}
                                        </option>
                                    ))}
                                </select>
                            </Field>
                            <Field label="Jabatan" error={mutateForm.errors.position_id} required>
                                <select
                                    value={mutateForm.data.position_id}
                                    onChange={(e) => mutateForm.setData('position_id', e.target.value)}
                                    className={inputClass}
                                >
                                    {placementOptions.positions.map((p) => (
                                        <option key={p.id} value={p.id}>
                                            {p.name}
                                        </option>
                                    ))}
                                </select>
                            </Field>
                        </div>

                        <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
                            <Field label="Tanggal Mulai Berlaku" error={mutateForm.errors.start_date} required>
                                <input
                                    type="date"
                                    value={mutateForm.data.start_date}
                                    onChange={(e) => mutateForm.setData('start_date', e.target.value)}
                                    className={inputClass}
                                />
                            </Field>
                            <Field label="Jenis Perubahan" error={mutateForm.errors.change_type} required>
                                <select
                                    value={mutateForm.data.change_type}
                                    onChange={(e) => mutateForm.setData('change_type', e.target.value)}
                                    className={inputClass}
                                >
                                    {employee.active_placement ? (
                                        placementOptions.change_types.map((ct) => (
                                            <option key={ct.value} value={ct.value}>
                                                {ct.label}
                                            </option>
                                        ))
                                    ) : (
                                        <option value="awal">Penempatan Awal</option>
                                    )}
                                </select>
                            </Field>
                        </div>

                        <Field label="Atasan Langsung" error={mutateForm.errors.direct_supervisor_id}>
                            <select
                                value={mutateForm.data.direct_supervisor_id}
                                onChange={(e) => mutateForm.setData('direct_supervisor_id', e.target.value)}
                                className={inputClass}
                            >
                                <option value="">— Tidak Ada —</option>
                                {placementOptions.supervisors.map((s) => (
                                    <option key={s.id} value={s.id}>
                                        {s.employee_number} — {s.full_name}
                                    </option>
                                ))}
                            </select>
                        </Field>

                        <Field label="Alasan / Nomor SK" error={mutateForm.errors.reason}>
                            <textarea
                                rows={2}
                                value={mutateForm.data.reason}
                                onChange={(e) => mutateForm.setData('reason', e.target.value)}
                                placeholder="Contoh: Kebutuhan operasional site baru"
                                className={inputClass}
                            />
                        </Field>

                        <div className="flex justify-end gap-2 pt-3">
                            <Button variant="secondary" onClick={() => setMutateOpen(false)}>
                                Batal
                            </Button>
                            <Button type="submit" disabled={mutateForm.processing}>
                                {mutateForm.processing ? 'Memproses...' : 'Simpan Penempatan'}
                            </Button>
                        </div>
                    </form>
                </Modal>
            )}

            {/* Modal Tambah Kontrak */}
            {canManage && placementOptions && (
                <Modal
                    open={contractOpen}
                    onClose={() => setContractOpen(false)}
                    title="Tambah Riwayat Kontrak Baru"
                    description="Kontrak sebelumnya akan otomatis diarsipkan tanpa dihapus."
                >
                    <form onSubmit={submitContract} className="space-y-4">
                        <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
                            <Field label="Jenis Kontrak" error={contractForm.errors.contract_type} required>
                                <select
                                    value={contractForm.data.contract_type}
                                    onChange={(e) => contractForm.setData('contract_type', e.target.value as 'PKWT' | 'PKWTT')}
                                    className={inputClass}
                                >
                                    {placementOptions.contract_types.map((ct) => (
                                        <option key={ct.value} value={ct.value}>
                                            {ct.label}
                                        </option>
                                    ))}
                                </select>
                            </Field>
                            <Field label="Nomor Kontrak" error={contractForm.errors.contract_number}>
                                <input
                                    value={contractForm.data.contract_number}
                                    onChange={(e) => contractForm.setData('contract_number', e.target.value)}
                                    placeholder="KTR/2026/001"
                                    className={`${inputClass} font-mono`}
                                />
                            </Field>
                        </div>
                        <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
                            <Field label="Tanggal Mulai" error={contractForm.errors.start_date} required>
                                <input
                                    type="date"
                                    value={contractForm.data.start_date}
                                    onChange={(e) => contractForm.setData('start_date', e.target.value)}
                                    className={inputClass}
                                />
                            </Field>
                            <Field label="Tanggal Berakhir" error={contractForm.errors.end_date} hint="Kosongkan untuk PKWTT.">
                                <input
                                    type="date"
                                    value={contractForm.data.end_date}
                                    onChange={(e) => contractForm.setData('end_date', e.target.value)}
                                    className={inputClass}
                                />
                            </Field>
                        </div>
                        <Field label="Catatan" error={contractForm.errors.notes}>
                            <textarea
                                rows={2}
                                value={contractForm.data.notes}
                                onChange={(e) => contractForm.setData('notes', e.target.value)}
                                className={inputClass}
                            />
                        </Field>
                        <div className="flex justify-end gap-2 pt-3">
                            <Button variant="secondary" onClick={() => setContractOpen(false)}>
                                Batal
                            </Button>
                            <Button type="submit" disabled={contractForm.processing}>
                                {contractForm.processing ? 'Menyimpan...' : 'Simpan Kontrak'}
                            </Button>
                        </div>
                    </form>
                </Modal>
            )}
        </AppLayout>
    );
}

function InfoItem({ label, children }: { label: string; children: React.ReactNode }) {
    return (
        <div>
            <p className="text-[11.5px] font-medium tracking-wider text-slate-500 uppercase">{label}</p>
            <div className="mt-1 text-[13.5px] text-slate-900">{children}</div>
        </div>
    );
}

function DetailRow({ label, value, mono }: { label: string; value?: string | null; mono?: boolean }) {
    return (
        <div className="flex flex-col gap-1 py-3 sm:flex-row sm:items-center sm:justify-between">
            <dt className="text-slate-500">{label}</dt>
            <dd className={`font-medium text-slate-900 sm:text-right ${mono ? 'font-mono text-[13px]' : ''}`}>
                {value || '—'}
            </dd>
        </div>
    );
}
