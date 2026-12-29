import React, { useState } from 'react';
import { router, useForm, usePage } from '@inertiajs/react';
import { Briefcase, Pencil, Plus, Search, Trash2 } from 'lucide-react';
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
import type { Department, Paginated, Position, SharedProps } from '@/types';
import { confirmDelete } from '@/lib/swal';

export default function Positions({
    positions,
    departments,
    filters,
}: {
    positions: Paginated<Position>;
    departments: Department[];
    filters: { search: string; department_id: number | null };
}) {
    const canManage = usePage<SharedProps>().props.auth.user?.permissions.can_manage_organization;
    const [search, setSearch] = useState(filters.search);
    const [deptFilter, setDeptFilter] = useState(filters.department_id ? String(filters.department_id) : '');
    const [modalOpen, setModalOpen] = useState(false);
    const [editing, setEditing] = useState<Position | null>(null);

    const { data, setData, post, put, processing, errors, reset, clearErrors } = useForm({
        department_id: '',
        code: '',
        name: '',
        level: '5',
        is_active: true,
    });

    const openCreate = () => {
        clearErrors();
        setEditing(null);
        reset();
        setData('level', '5');
        setModalOpen(true);
    };

    const openEdit = (pos: Position) => {
        clearErrors();
        setEditing(pos);
        setData({
            department_id: pos.department_id ? String(pos.department_id) : '',
            code: pos.code,
            name: pos.name,
            level: String(pos.level),
            is_active: pos.is_active,
        });
        setModalOpen(true);
    };

    const handleSubmit = (e: React.FormEvent) => {
        e.preventDefault();
        if (editing) {
            put(route('positions.update', editing.id), { onSuccess: () => setModalOpen(false) });
        } else {
            post(route('positions.store'), { onSuccess: () => setModalOpen(false) });
        }
    };

    const handleDelete = async (pos: Position) => {
        const ok = await confirmDelete({
            itemName: pos.name,
            actionLabel: 'Nonaktifkan jabatan',
            text: 'Jabatan akan dinonaktifkan dari pilihan aktif, sementara riwayat karyawan tetap tersimpan.',
            confirmText: 'Ya, Nonaktifkan',
        });
        if (ok) {
            router.delete(route('positions.destroy', pos.id));
        }
    };

    const applyFilter = (e: React.FormEvent) => {
        e.preventDefault();
        router.get(
            route('positions.index'),
            { search: search || undefined, department_id: deptFilter || undefined },
            { preserveState: true, replace: true },
        );
    };

    return (
        <AppLayout
            title="Master Jabatan"
            subtitle="Daftar posisi dan level jabatan karyawan."
            actions={
                canManage ? (
                    <Button size="sm" onClick={openCreate}>
                        <Plus className="h-4 w-4" />
                        Tambah Jabatan
                    </Button>
                ) : undefined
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
                                placeholder="Cari kode atau nama jabatan..."
                                className={`${inputClass} pl-9`}
                            />
                        </div>
                        <select
                            value={deptFilter}
                            onChange={(e) => setDeptFilter(e.target.value)}
                            className={`${inputClass} sm:w-64`}
                        >
                            <option value="">Semua Departemen</option>
                            {departments.map((d) => (
                                <option key={d.id} value={d.id}>
                                    {d.name}
                                </option>
                            ))}
                        </select>
                        <Button type="submit" variant="secondary" size="sm">
                            Terapkan
                        </Button>
                    </form>
                </div>

                {positions.data.length === 0 ? (
                    <EmptyState
                        icon={Briefcase}
                        title="Belum ada jabatan"
                        description="Tambahkan jabatan untuk digunakan pada data karyawan dan riwayat penempatan."
                    />
                ) : (
                    <div className="overflow-x-auto">
                        <table className="min-w-full divide-y divide-slate-100 text-[13.5px]">
                            <thead className="bg-slate-50/70 text-left text-[11.5px] font-semibold tracking-wider text-slate-500 uppercase">
                                <tr>
                                    <th className="px-5 py-3">Kode</th>
                                    <th className="px-5 py-3">Nama Jabatan</th>
                                    <th className="px-5 py-3">Departemen</th>
                                    <th className="px-5 py-3 text-center">Level</th>
                                    <th className="px-5 py-3 text-center">Karyawan</th>
                                    <th className="px-5 py-3">Status</th>
                                    {canManage && <th className="px-5 py-3 text-right">Aksi</th>}
                                </tr>
                            </thead>
                            <tbody className="divide-y divide-slate-100 bg-white">
                                {positions.data.map((pos) => (
                                    <tr key={pos.id} className="hover:bg-slate-50/60">
                                        <td className="px-5 py-3.5 font-mono text-[12.5px] font-medium text-slate-700">
                                            {pos.code}
                                        </td>
                                        <td className="px-5 py-3.5 font-semibold text-slate-900">{pos.name}</td>
                                        <td className="px-5 py-3.5 text-slate-600">{pos.department?.name ?? 'Lintas Departemen'}</td>
                                        <td className="px-5 py-3.5 text-center tabular-nums">
                                            <Badge tone="brand">Level {pos.level}</Badge>
                                        </td>
                                        <td className="px-5 py-3.5 text-center tabular-nums text-slate-700">
                                            {pos.employees_count ?? 0}
                                        </td>
                                        <td className="px-5 py-3.5">
                                            <Badge tone={pos.is_active ? 'success' : 'neutral'}>
                                                {pos.is_active ? 'Aktif' : 'Nonaktif'}
                                            </Badge>
                                        </td>
                                        {canManage && (
                                            <td className="px-5 py-3.5 text-right whitespace-nowrap">
                                                <div className="inline-flex gap-1">
                                                    <button
                                                        type="button"
                                                        onClick={() => openEdit(pos)}
                                                        className="rounded-lg p-1.5 text-slate-500 hover:bg-slate-100 hover:text-slate-800"
                                                    >
                                                        <Pencil className="h-4 w-4" />
                                                    </button>
                                                    <button
                                                        type="button"
                                                        onClick={() => handleDelete(pos)}
                                                        className="rounded-lg p-1.5 text-slate-500 hover:bg-rose-50 hover:text-rose-600"
                                                    >
                                                        <Trash2 className="h-4 w-4" />
                                                    </button>
                                                </div>
                                            </td>
                                        )}
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                )}
                <Pagination links={positions.links} from={positions.from} to={positions.to} total={positions.total} />
            </Card>

            <Modal
                open={modalOpen}
                onClose={() => setModalOpen(false)}
                title={editing ? 'Ubah Jabatan' : 'Tambah Jabatan'}
            >
                <form onSubmit={handleSubmit} className="space-y-4">
                    <div className="grid grid-cols-1 gap-4 sm:grid-cols-3">
                        <Field label="Kode" error={errors.code} required>
                            <input
                                value={data.code}
                                onChange={(e) => setData('code', e.target.value.toUpperCase())}
                                placeholder="SPV"
                                className={`${inputClass} font-mono`}
                            />
                        </Field>
                        <div className="sm:col-span-2">
                            <Field label="Nama Jabatan" error={errors.name} required>
                                <input
                                    value={data.name}
                                    onChange={(e) => setData('name', e.target.value)}
                                    className={inputClass}
                                />
                            </Field>
                        </div>
                    </div>
                    <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
                        <Field label="Departemen" error={errors.department_id}>
                            <select
                                value={data.department_id}
                                onChange={(e) => setData('department_id', e.target.value)}
                                className={inputClass}
                            >
                                <option value="">— Lintas Departemen —</option>
                                {departments.map((d) => (
                                    <option key={d.id} value={d.id}>
                                        {d.name}
                                    </option>
                                ))}
                            </select>
                        </Field>
                        <Field label="Level" error={errors.level} hint="1 = tertinggi" required>
                            <input
                                type="number"
                                min={1}
                                max={20}
                                value={data.level}
                                onChange={(e) => setData('level', e.target.value)}
                                className={inputClass}
                            />
                        </Field>
                    </div>
                    <label className="flex items-center gap-2 text-[13px] text-slate-700">
                        <input
                            type="checkbox"
                            checked={data.is_active}
                            onChange={(e) => setData('is_active', e.target.checked)}
                            className="h-4 w-4 rounded border-slate-300 text-[#0d9488]"
                        />
                        Jabatan aktif
                    </label>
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
