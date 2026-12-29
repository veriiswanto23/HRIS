import React, { useState } from 'react';
import { router, useForm } from '@inertiajs/react';
import { Pencil, Plus, Search, UserCog } from 'lucide-react';
import AppLayout from '@/Layouts/AppLayout';
import {
    Badge,
    Button,
    Card,
    EmptyState,
    Field,
    Modal,
    Pagination,
    inputClass,
} from '@/Components/UI';
import { roleBadgeTone } from '@/lib/format';
import type { Paginated, SelectOption } from '@/types';

interface ManagedUser {
    id: number;
    name: string;
    email: string;
    role: string;
    role_label: string;
    is_active: boolean;
    must_change_password: boolean;
    last_login_at: string | null;
    employee: { id: number; employee_number: string; full_name: string } | null;
    region_ids: number[];
    site_ids: number[];
    scope_labels: string[];
}

export default function UsersIndex({
    users,
    filters,
    options,
}: {
    users: Paginated<ManagedUser>;
    filters: { search: string; role: string };
    options: {
        roles: SelectOption[];
        regions: Array<{ id: number; code: string; name: string }>;
        sites: Array<{ id: number; region_id: number; code: string; name: string }>;
        employees: Array<{ id: number; employee_number: string; full_name: string }>;
    };
}) {
    const [search, setSearch] = useState(filters.search);
    const [roleFilter, setRoleFilter] = useState(filters.role);
    const [modalOpen, setModalOpen] = useState(false);
    const [editing, setEditing] = useState<ManagedUser | null>(null);

    const { data, setData, post, put, processing, errors, reset, clearErrors } = useForm({
        name: '',
        email: '',
        password: '',
        role: 'teknisi_cam_gps',
        employee_id: '',
        is_active: true,
        must_change_password: true,
        region_ids: [] as number[],
        site_ids: [] as number[],
    });

    const openCreate = () => {
        clearErrors();
        setEditing(null);
        reset();
        setModalOpen(true);
    };

    const openEdit = (u: ManagedUser) => {
        clearErrors();
        setEditing(u);
        setData({
            name: u.name,
            email: u.email,
            password: '',
            role: u.role,
            employee_id: u.employee ? String(u.employee.id) : '',
            is_active: u.is_active,
            must_change_password: u.must_change_password,
            region_ids: u.region_ids,
            site_ids: u.site_ids,
        });
        setModalOpen(true);
    };

    const toggleId = (listKey: 'region_ids' | 'site_ids', id: number) => {
        const current = data[listKey];
        const next = current.includes(id) ? current.filter((x) => x !== id) : [...current, id];
        setData(listKey, next);
    };

    const handleSubmit = (e: React.FormEvent) => {
        e.preventDefault();
        if (editing) {
            put(route('users.update', editing.id), { onSuccess: () => setModalOpen(false) });
        } else {
            post(route('users.store'), { onSuccess: () => setModalOpen(false) });
        }
    };

    const applyFilter = (e: React.FormEvent) => {
        e.preventDefault();
        router.get(
            route('users.index'),
            { search: search || undefined, role: roleFilter || undefined },
            { preserveState: true, replace: true },
        );
    };

    return (
        <AppLayout
            title="Pengguna & Role"
            subtitle="Kelola akun login, hak akses role, dan cakupan wilayah/site Supervisor."
            actions={
                <Button size="sm" onClick={openCreate}>
                    <Plus className="h-4 w-4" />
                    Tambah Pengguna
                </Button>
            }
        >
            <Card>
                <div className="border-b border-slate-100 p-4">
                    <form onSubmit={applyFilter} className="flex flex-col gap-2 sm:flex-row">
                        <div className="relative flex-1 sm:max-w-sm">
                            <Search className="absolute top-1/2 left-3 h-4 w-4 -translate-y-1/2 text-slate-400" />
                            <input
                                type="text"
                                value={search}
                                onChange={(e) => setSearch(e.target.value)}
                                placeholder="Cari nama atau email pengguna..."
                                className={`${inputClass} pl-9`}
                            />
                        </div>
                        <select
                            value={roleFilter}
                            onChange={(e) => setRoleFilter(e.target.value)}
                            className={`${inputClass} sm:w-48`}
                        >
                            <option value="">Semua Role</option>
                            {options.roles.map((r) => (
                                <option key={r.value} value={r.value}>
                                    {r.label}
                                </option>
                            ))}
                        </select>
                        <Button type="submit" variant="secondary" size="sm">
                            Terapkan
                        </Button>
                    </form>
                </div>

                {users.data.length === 0 ? (
                    <EmptyState
                        icon={UserCog}
                        title="Tidak ada pengguna ditemukan"
                        description="Ubah filter pencarian untuk melihat akun pengguna lainnya."
                    />
                ) : (
                    <div className="overflow-x-auto">
                        <table className="min-w-full divide-y divide-slate-100 text-[13px]">
                            <thead className="bg-slate-50/70 text-left text-[11.5px] font-semibold tracking-wider text-slate-500 uppercase">
                                <tr>
                                    <th className="px-5 py-3">Pengguna</th>
                                    <th className="px-5 py-3">Role</th>
                                    <th className="px-5 py-3">Cakupan Akses</th>
                                    <th className="px-5 py-3">Login Terakhir</th>
                                    <th className="px-5 py-3">Status</th>
                                    <th className="px-5 py-3 text-right">Aksi</th>
                                </tr>
                            </thead>
                            <tbody className="divide-y divide-slate-100 bg-white">
                                {users.data.map((u) => (
                                    <tr key={u.id} className="hover:bg-slate-50/60">
                                        <td className="px-5 py-3.5">
                                            <p className="font-semibold text-slate-900">{u.name}</p>
                                            <p className="text-[12px] text-slate-500">{u.email}</p>
                                            {u.employee && (
                                                <p className="font-mono text-[11px] text-slate-400">
                                                    {u.employee.employee_number} · {u.employee.full_name}
                                                </p>
                                            )}
                                        </td>
                                        <td className="px-5 py-3.5 whitespace-nowrap">
                                            <Badge tone={roleBadgeTone(u.role)}>{u.role_label}</Badge>
                                        </td>
                                        <td className="px-5 py-3.5 text-slate-600">
                                            {u.role === 'control_room' || u.role === 'command_center' ? (
                                                u.scope_labels.length > 0 ? (
                                                    <div className="flex flex-wrap gap-1">
                                                        {u.scope_labels.map((label, i) => (
                                                            <Badge key={i} tone="warning">
                                                                {label}
                                                            </Badge>
                                                        ))}
                                                    </div>
                                                ) : (
                                                    <span className="text-[12px] text-rose-600">Belum diatur</span>
                                                )
                                            ) : u.role === 'teknisi_cam_gps' ? (
                                                <span className="text-[12px] text-slate-500">Hanya data pribadi</span>
                                            ) : (
                                                <span className="text-[12px] text-slate-500">Seluruh wilayah</span>
                                            )}
                                        </td>
                                        <td className="px-5 py-3.5 whitespace-nowrap tabular-nums text-slate-500">
                                            {u.last_login_at ?? '—'}
                                        </td>
                                        <td className="px-5 py-3.5 whitespace-nowrap">
                                            <Badge tone={u.is_active ? 'success' : 'neutral'}>
                                                {u.is_active ? 'Aktif' : 'Nonaktif'}
                                            </Badge>
                                        </td>
                                        <td className="px-5 py-3.5 text-right whitespace-nowrap">
                                            <button
                                                type="button"
                                                onClick={() => openEdit(u)}
                                                className="rounded-lg p-1.5 text-slate-500 hover:bg-slate-100 hover:text-slate-800"
                                                title="Ubah"
                                            >
                                                <Pencil className="h-4 w-4" />
                                            </button>
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                )}

                <Pagination links={users.links} from={users.from} to={users.to} total={users.total} />
            </Card>

            <Modal
                open={modalOpen}
                onClose={() => setModalOpen(false)}
                title={editing ? `Ubah Akun — ${editing.email}` : 'Tambah Pengguna Baru'}
                maxWidth="xl"
            >
                <form onSubmit={handleSubmit} className="space-y-4">
                    <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
                        <Field label="Nama Tampilan" error={errors.name} required>
                            <input
                                value={data.name}
                                onChange={(e) => setData('name', e.target.value)}
                                className={inputClass}
                            />
                        </Field>
                        <Field label="Email Login" error={errors.email} required>
                            <input
                                type="email"
                                value={data.email}
                                onChange={(e) => setData('email', e.target.value)}
                                className={inputClass}
                            />
                        </Field>
                    </div>

                    <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
                        <Field label="Role Hak Akses" error={errors.role} required>
                            <select
                                value={data.role}
                                onChange={(e) => setData('role', e.target.value)}
                                className={inputClass}
                            >
                                {options.roles.map((r) => (
                                    <option key={r.value} value={r.value}>
                                        {r.label}
                                    </option>
                                ))}
                            </select>
                        </Field>
                        <Field
                            label={editing ? 'Password Baru (Opsional)' : 'Password Awal'}
                            error={errors.password}
                            required={!editing}
                            hint="Min. 8 karakter, huruf besar, kecil, dan angka."
                        >
                            <input
                                type="password"
                                value={data.password}
                                onChange={(e) => setData('password', e.target.value)}
                                className={inputClass}
                            />
                        </Field>
                    </div>

                    <Field label="Tautkan ke Data Karyawan" error={errors.employee_id}>
                        <select
                            value={data.employee_id}
                            onChange={(e) => setData('employee_id', e.target.value)}
                            className={inputClass}
                        >
                            <option value="">— Tidak Terhubung —</option>
                            {options.employees.map((emp) => (
                                <option key={emp.id} value={emp.id}>
                                    {emp.employee_number} — {emp.full_name}
                                </option>
                            ))}
                        </select>
                    </Field>

                    {(data.role === 'control_room' || data.role === 'command_center') && (
                        <div className="space-y-3 rounded-xl border border-amber-200 bg-amber-50/50 p-4">
                            <p className="text-[13px] font-semibold text-amber-900">
                                Cakupan Akses Control Room / Command Center (Wilayah dan/atau Site)
                            </p>
                            <p className="text-[12px] text-amber-800/80">
                                Pilih satu atau lebih Wilayah (mencakup semua site di dalamnya) atau Site tertentu saja.
                            </p>
                            <div>
                                <p className="mb-1.5 text-[12px] font-medium text-slate-700">Wilayah</p>
                                <div className="grid grid-cols-1 gap-1.5 sm:grid-cols-2">
                                    {options.regions.map((r) => (
                                        <label
                                            key={r.id}
                                            className="flex items-center gap-2 rounded-lg border border-slate-200 bg-white px-3 py-2 text-[12.5px] text-slate-700"
                                        >
                                            <input
                                                type="checkbox"
                                                checked={data.region_ids.includes(r.id)}
                                                onChange={() => toggleId('region_ids', r.id)}
                                                className="h-4 w-4 rounded border-slate-300 text-[#0d9488]"
                                            />
                                            <span className="truncate">{r.name}</span>
                                        </label>
                                    ))}
                                </div>
                            </div>
                            <div>
                                <p className="mb-1.5 text-[12px] font-medium text-slate-700">Site Spesifik</p>
                                <div className="grid grid-cols-1 gap-1.5 sm:grid-cols-2">
                                    {options.sites.map((s) => (
                                        <label
                                            key={s.id}
                                            className="flex items-center gap-2 rounded-lg border border-slate-200 bg-white px-3 py-2 text-[12.5px] text-slate-700"
                                        >
                                            <input
                                                type="checkbox"
                                                checked={data.site_ids.includes(s.id)}
                                                onChange={() => toggleId('site_ids', s.id)}
                                                className="h-4 w-4 rounded border-slate-300 text-[#0d9488]"
                                            />
                                            <span className="truncate">{s.name}</span>
                                        </label>
                                    ))}
                                </div>
                            </div>
                        </div>
                    )}

                    <div className="flex flex-wrap gap-5 pt-1">
                        <label className="flex items-center gap-2 text-[13px] text-slate-700">
                            <input
                                type="checkbox"
                                checked={data.is_active}
                                onChange={(e) => setData('is_active', e.target.checked)}
                                className="h-4 w-4 rounded border-slate-300 text-[#0d9488]"
                            />
                            Akun aktif
                        </label>
                        <label className="flex items-center gap-2 text-[13px] text-slate-700">
                            <input
                                type="checkbox"
                                checked={data.must_change_password}
                                onChange={(e) => setData('must_change_password', e.target.checked)}
                                className="h-4 w-4 rounded border-slate-300 text-[#0d9488]"
                            />
                            Wajib ganti password saat login berikutnya
                        </label>
                    </div>

                    <div className="flex justify-end gap-2 pt-3">
                        <Button variant="secondary" onClick={() => setModalOpen(false)}>
                            Batal
                        </Button>
                        <Button type="submit" disabled={processing}>
                            {processing ? 'Menyimpan...' : 'Simpan'}
                        </Button>
                    </div>
                </form>
            </Modal>
        </AppLayout>
    );
}
