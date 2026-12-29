import React, { useMemo } from 'react';
import { Link, useForm } from '@inertiajs/react';
import { ArrowLeft, Lock, Save } from 'lucide-react';
import AppLayout from '@/Layouts/AppLayout';
import { Button, Card, CardHeader, Field, inputClass } from '@/Components/UI';
import type { Employee, SelectOption } from '@/types';

interface FormOptions {
    offices: Array<{ id: number; code: string; name: string }>;
    regions: Array<{ id: number; office_id: number; code: string; name: string }>;
    sites: Array<{ id: number; region_id: number; code: string; name: string }>;
    departments: Array<{ id: number; code: string; name: string }>;
    positions: Array<{ id: number; department_id: number | null; code: string; name: string; level: number }>;
    supervisors: Array<{ id: number; employee_number: string; full_name: string }>;
    statuses: SelectOption[];
    contract_types: SelectOption[];
}

export default function EmployeeForm({
    employee,
    options,
}: {
    employee: Employee | null;
    options: FormOptions;
}) {
    const isEdit = employee !== null;

    const { data, setData, post, put, processing, errors } = useForm({
        employee_number: employee?.employee_number ?? '',
        full_name: employee?.full_name ?? '',
        email: employee?.email ?? '',
        phone: employee?.phone ?? '',
        birth_date: employee?.birth_date ?? '',
        address: employee?.address ?? '',
        join_date: employee?.join_date ?? new Date().toISOString().slice(0, 10),
        status: employee?.status ?? 'aktif',
        contract_type: employee?.contract_type ?? 'PKWT',
        contract_start_date: employee?.contract_start_date ?? new Date().toISOString().slice(0, 10),
        contract_end_date: employee?.contract_end_date ?? '',
        department_id: employee ? String(employee.department_id) : '',
        position_id: employee ? String(employee.position_id) : '',
        direct_supervisor_id: employee?.direct_supervisor_id ? String(employee.direct_supervisor_id) : '',
        nik_ktp: employee?.nik_ktp ?? '',
        npwp: employee?.npwp ?? '',
        bpjs_number: employee?.bpjs_number ?? '',
        bank_name: employee?.bank_name ?? '',
        bank_account_name: employee?.bank_account_name ?? '',
        bank_account_number: employee?.bank_account_number ?? '',

        // Penempatan awal (hanya saat create)
        place_now: !isEdit,
        placement_office_id: '',
        placement_region_id: '',
        placement_site_id: '',
        placement_start_date: new Date().toISOString().slice(0, 10),
        placement_reason: '',
    });

    const availableRegions = useMemo(
        () => options.regions.filter((r) => String(r.office_id) === data.placement_office_id),
        [data.placement_office_id, options.regions],
    );

    const availableSites = useMemo(
        () => options.sites.filter((s) => String(s.region_id) === data.placement_region_id),
        [data.placement_region_id, options.sites],
    );

    const handleSubmit = (e: React.FormEvent) => {
        e.preventDefault();
        if (isEdit && employee) {
            put(route('employees.update', employee.id));
        } else {
            post(route('employees.store'));
        }
    };

    return (
        <AppLayout
            title={isEdit ? `Ubah Karyawan — ${employee.full_name}` : 'Tambah Karyawan Baru'}
            subtitle={
                isEdit
                    ? 'Untuk mutasi lokasi/jabatan gunakan tombol Mutasi di halaman detail karyawan.'
                    : 'Lengkapi identitas, kontrak awal, data sensitif, dan penempatan pertama.'
            }
            actions={
                <Link href={isEdit && employee ? route('employees.show', employee.id) : route('employees.index')}>
                    <Button variant="secondary" size="sm">
                        <ArrowLeft className="h-4 w-4" />
                        Kembali
                    </Button>
                </Link>
            }
        >
            <form onSubmit={handleSubmit} className="mx-auto max-w-4xl space-y-6">
                {/* Identitas Dasar */}
                <Card>
                    <CardHeader title="Identitas Pribadi" description="Data utama yang digunakan untuk identifikasi karyawan." />
                    <div className="grid grid-cols-1 gap-4 p-5 sm:grid-cols-2 sm:p-6">
                        <Field label="Nomor Induk Karyawan" error={errors.employee_number} required>
                            <input
                                value={data.employee_number}
                                onChange={(e) => setData('employee_number', e.target.value.toUpperCase())}
                                placeholder="EMP-0013"
                                className={`${inputClass} font-mono`}
                            />
                        </Field>
                        <Field label="Nama Lengkap" error={errors.full_name} required>
                            <input
                                value={data.full_name}
                                onChange={(e) => setData('full_name', e.target.value)}
                                className={inputClass}
                            />
                        </Field>
                        <Field label="Email" error={errors.email}>
                            <input
                                type="email"
                                value={data.email}
                                onChange={(e) => setData('email', e.target.value)}
                                className={inputClass}
                            />
                        </Field>
                        <Field label="Nomor HP" error={errors.phone}>
                            <input
                                value={data.phone}
                                onChange={(e) => setData('phone', e.target.value)}
                                placeholder="08xxxxxxxxxx"
                                className={inputClass}
                            />
                        </Field>
                        <Field label="Tanggal Lahir" error={errors.birth_date}>
                            <input
                                type="date"
                                value={data.birth_date}
                                onChange={(e) => setData('birth_date', e.target.value)}
                                className={inputClass}
                            />
                        </Field>
                        <Field label="Tanggal Bergabung" error={errors.join_date} required>
                            <input
                                type="date"
                                value={data.join_date}
                                onChange={(e) => setData('join_date', e.target.value)}
                                className={inputClass}
                            />
                        </Field>
                        <div className="sm:col-span-2">
                            <Field label="Alamat Domisili" error={errors.address}>
                                <textarea
                                    rows={2}
                                    value={data.address}
                                    onChange={(e) => setData('address', e.target.value)}
                                    className={inputClass}
                                />
                            </Field>
                        </div>
                    </div>
                </Card>

                {/* Kepegawaian & Kontrak */}
                <Card>
                    <CardHeader title="Kepegawaian &amp; Kontrak" description="Status kerja, kontrak PKWT/PKWTT, dan struktur pelaporan." />
                    <div className="grid grid-cols-1 gap-4 p-5 sm:grid-cols-2 sm:p-6">
                        <Field label="Status Karyawan" error={errors.status} required>
                            <select value={data.status} onChange={(e) => setData('status', e.target.value as Employee['status'])} className={inputClass}>
                                {options.statuses.map((st) => (
                                    <option key={st.value} value={st.value}>
                                        {st.label}
                                    </option>
                                ))}
                            </select>
                        </Field>
                        <Field label="Jenis Kontrak" error={errors.contract_type} required>
                            <select
                                value={data.contract_type}
                                onChange={(e) => setData('contract_type', e.target.value as 'PKWT' | 'PKWTT')}
                                className={inputClass}
                            >
                                {options.contract_types.map((ct) => (
                                    <option key={ct.value} value={ct.value}>
                                        {ct.label}
                                    </option>
                                ))}
                            </select>
                        </Field>
                        <Field label="Tanggal Mulai Kontrak" error={errors.contract_start_date} required>
                            <input
                                type="date"
                                value={data.contract_start_date}
                                onChange={(e) => setData('contract_start_date', e.target.value)}
                                className={inputClass}
                            />
                        </Field>
                        <Field
                            label="Tanggal Akhir Kontrak"
                            error={errors.contract_end_date}
                            hint="Kosongkan untuk PKWTT (karyawan tetap)."
                        >
                            <input
                                type="date"
                                value={data.contract_end_date}
                                onChange={(e) => setData('contract_end_date', e.target.value)}
                                className={inputClass}
                            />
                        </Field>
                        <Field label="Departemen" error={errors.department_id} required>
                            <select
                                value={data.department_id}
                                onChange={(e) => setData('department_id', e.target.value)}
                                className={inputClass}
                            >
                                <option value="">— Pilih Departemen —</option>
                                {options.departments.map((d) => (
                                    <option key={d.id} value={d.id}>
                                        {d.name}
                                    </option>
                                ))}
                            </select>
                        </Field>
                        <Field label="Jabatan" error={errors.position_id} required>
                            <select
                                value={data.position_id}
                                onChange={(e) => setData('position_id', e.target.value)}
                                className={inputClass}
                            >
                                <option value="">— Pilih Jabatan —</option>
                                {options.positions.map((p) => (
                                    <option key={p.id} value={p.id}>
                                        {p.name}
                                    </option>
                                ))}
                            </select>
                        </Field>
                        <div className="sm:col-span-2">
                            <Field label="Atasan Langsung" error={errors.direct_supervisor_id}>
                                <select
                                    value={data.direct_supervisor_id}
                                    onChange={(e) => setData('direct_supervisor_id', e.target.value)}
                                    className={inputClass}
                                >
                                    <option value="">— Tidak Ada / Pimpinan Puncak —</option>
                                    {options.supervisors.map((s) => (
                                        <option key={s.id} value={s.id}>
                                            {s.employee_number} — {s.full_name}
                                        </option>
                                    ))}
                                </select>
                            </Field>
                        </div>
                    </div>
                </Card>

                {/* Data Sensitif */}
                <Card>
                    <CardHeader
                        title="Data Sensitif (Terenkripsi)"
                        description="NIK KTP, NPWP, BPJS, dan rekening bank dienkripsi di database dan hanya terlihat penuh oleh Super Admin & HR."
                        action={<Lock className="h-4 w-4 text-[#0d9488]" />}
                    />
                    <div className="grid grid-cols-1 gap-4 p-5 sm:grid-cols-2 sm:p-6">
                        <Field label="NIK KTP" error={errors.nik_ktp}>
                            <input
                                value={data.nik_ktp}
                                onChange={(e) => setData('nik_ktp', e.target.value)}
                                className={`${inputClass} font-mono`}
                            />
                        </Field>
                        <Field label="NPWP" error={errors.npwp}>
                            <input
                                value={data.npwp}
                                onChange={(e) => setData('npwp', e.target.value)}
                                className={`${inputClass} font-mono`}
                            />
                        </Field>
                        <Field label="Nomor BPJS" error={errors.bpjs_number}>
                            <input
                                value={data.bpjs_number}
                                onChange={(e) => setData('bpjs_number', e.target.value)}
                                className={`${inputClass} font-mono`}
                            />
                        </Field>
                        <Field label="Nama Bank" error={errors.bank_name}>
                            <input
                                value={data.bank_name}
                                onChange={(e) => setData('bank_name', e.target.value)}
                                placeholder="BCA / Mandiri / BRI / BNI"
                                className={inputClass}
                            />
                        </Field>
                        <Field label="Nama Pemilik Rekening" error={errors.bank_account_name}>
                            <input
                                value={data.bank_account_name}
                                onChange={(e) => setData('bank_account_name', e.target.value)}
                                className={inputClass}
                            />
                        </Field>
                        <Field label="Nomor Rekening" error={errors.bank_account_number}>
                            <input
                                value={data.bank_account_number}
                                onChange={(e) => setData('bank_account_number', e.target.value)}
                                className={`${inputClass} font-mono`}
                            />
                        </Field>
                    </div>
                </Card>

                {/* Penempatan Awal (Create Only) */}
                {!isEdit && (
                    <Card>
                        <CardHeader
                            title="Penempatan Awal"
                            description="Opsional — Anda juga dapat menambahkan penempatan nanti melalui halaman detail karyawan."
                            action={
                                <label className="inline-flex items-center gap-2 text-[13px] font-medium text-slate-700">
                                    <input
                                        type="checkbox"
                                        checked={data.place_now}
                                        onChange={(e) => setData('place_now', e.target.checked)}
                                        className="h-4 w-4 rounded border-slate-300 text-[#0d9488]"
                                    />
                                    Tempatkan sekarang
                                </label>
                            }
                        />
                        {data.place_now && (
                            <div className="grid grid-cols-1 gap-4 p-5 sm:grid-cols-2 sm:p-6">
                                <Field label="Kantor" error={errors.placement_office_id} required>
                                    <select
                                        value={data.placement_office_id}
                                        onChange={(e) => {
                                            setData((prev) => ({
                                                ...prev,
                                                placement_office_id: e.target.value,
                                                placement_region_id: '',
                                                placement_site_id: '',
                                            }));
                                        }}
                                        className={inputClass}
                                    >
                                        <option value="">— Pilih Kantor —</option>
                                        {options.offices.map((o) => (
                                            <option key={o.id} value={o.id}>
                                                {o.name}
                                            </option>
                                        ))}
                                    </select>
                                </Field>
                                <Field label="Wilayah" error={errors.placement_region_id} required>
                                    <select
                                        value={data.placement_region_id}
                                        onChange={(e) => {
                                            setData((prev) => ({
                                                ...prev,
                                                placement_region_id: e.target.value,
                                                placement_site_id: '',
                                            }));
                                        }}
                                        disabled={!data.placement_office_id}
                                        className={inputClass}
                                    >
                                        <option value="">— Pilih Wilayah —</option>
                                        {availableRegions.map((r) => (
                                            <option key={r.id} value={r.id}>
                                                {r.name}
                                            </option>
                                        ))}
                                    </select>
                                </Field>
                                <Field
                                    label="Site"
                                    error={errors.placement_site_id}
                                    hint="Kosongkan bila bertugas langsung di kantor pusat."
                                >
                                    <select
                                        value={data.placement_site_id}
                                        onChange={(e) => setData('placement_site_id', e.target.value)}
                                        disabled={!data.placement_region_id}
                                        className={inputClass}
                                    >
                                        <option value="">— Langsung di Kantor (Tanpa Site) —</option>
                                        {availableSites.map((s) => (
                                            <option key={s.id} value={s.id}>
                                                {s.name}
                                            </option>
                                        ))}
                                    </select>
                                </Field>
                                <Field label="Tanggal Mulai Penempatan" error={errors.placement_start_date} required>
                                    <input
                                        type="date"
                                        value={data.placement_start_date}
                                        onChange={(e) => setData('placement_start_date', e.target.value)}
                                        className={inputClass}
                                    />
                                </Field>
                                <div className="sm:col-span-2">
                                    <Field label="Catatan Penempatan" error={errors.placement_reason}>
                                        <input
                                            value={data.placement_reason}
                                            onChange={(e) => setData('placement_reason', e.target.value)}
                                            placeholder="Penempatan awal karyawan baru"
                                            className={inputClass}
                                        />
                                    </Field>
                                </div>
                            </div>
                        )}
                    </Card>
                )}

                <div className="flex items-center justify-end gap-3">
                    <Link href={isEdit && employee ? route('employees.show', employee.id) : route('employees.index')}>
                        <Button variant="secondary">Batal</Button>
                    </Link>
                    <Button type="submit" disabled={processing}>
                        <Save className="h-4 w-4" />
                        {processing ? 'Menyimpan...' : isEdit ? 'Simpan Perubahan' : 'Simpan Karyawan'}
                    </Button>
                </div>
            </form>
        </AppLayout>
    );
}
