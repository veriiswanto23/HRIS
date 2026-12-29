import React, { useState } from 'react';
import { router, useForm, usePage } from '@inertiajs/react';
import { Network, Pencil, Plus, Search, Trash2 } from 'lucide-react';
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
import type { Department, Paginated, SharedProps } from '@/types';
import { confirmDelete } from '@/lib/swal';

export default function Departments({
    departments,
    filters,
}: {
    departments: Paginated<Department>;
    filters: { search: string };
}) {
    const canManage = usePage<SharedProps>().props.auth.user?.permissions.can_manage_organization;
    const [search, setSearch] = useState(filters.search);
    const [modalOpen, setModalOpen] = useState(false);
    const [editing, setEditing] = useState<Department | null>(null);

    const { data, setData, post, put, processing, errors, reset, clearErrors } = useForm({
        code: '',
        name: '',
        description: '',
        is_active: true,
    });

    const openCreate = () => {
        clearErrors();
        setEditing(null);
        reset();
        setModalOpen(true);
    };

    const openEdit = (dept: Department) => {
        clearErrors();
        setEditing(dept);
        setData({
            code: dept.code,
            name: dept.name,
            description: dept.description ?? '',
            is_active: dept.is_active,
        });
        setModalOpen(true);
    };

    const handleSubmit = (e: React.FormEvent) => {
        e.preventDefault();
        if (editing) {
            put(route('departments.update', editing.id), { onSuccess: () => setModalOpen(false) });
        } else {
            post(route('departments.store'), { onSuccess: () => setModalOpen(false) });
        }
    };

    const handleDelete = async (dept: Department) => {
        const ok = await confirmDelete({
            itemName: dept.name,
            actionLabel: 'Nonaktifkan departemen',
            text: 'Departemen akan dinonaktifkan dari pilihan aktif, sementara riwayat data tetap tersimpan.',
            confirmText: 'Ya, Nonaktifkan',
        });
        if (ok) {
            router.delete(route('departments.destroy', dept.id));
        }
    };

    const handleSearch = (e: React.FormEvent) => {
        e.preventDefault();
        router.get(route('departments.index'), { search: search || undefined }, { preserveState: true, replace: true });
    };

    return (
        <AppLayout
            title="Master Departemen"
            subtitle="Pengelompokan unit kerja di kantor maupun site."
            actions={
                canManage ? (
                    <Button size="sm" onClick={openCreate}>
                        <Plus className="h-4 w-4" />
                        Tambah Departemen
                    </Button>
                ) : undefined
            }
        >
            <Card>
                <div className="border-b border-slate-100 p-4">
                    <form onSubmit={handleSearch} className="flex max-w-md gap-2">
                        <div className="relative flex-1">
                            <Search className="absolute top-1/2 left-3 h-4 w-4 -translate-y-1/2 text-slate-400" />
                            <input
                                type="text"
                                value={search}
                                onChange={(e) => setSearch(e.target.value)}
                                placeholder="Cari kode atau nama departemen..."
                                className={`${inputClass} pl-9`}
                            />
                        </div>
                        <Button type="submit" variant="secondary" size="sm">
                            Cari
                        </Button>
                    </form>
                </div>

                {departments.data.length === 0 ? (
                    <EmptyState
                        icon={Network}
                        title="Belum ada departemen"
                        description="Tambahkan departemen perusahaan untuk mengelompokkan jabatan dan karyawan."
                    />
                ) : (
                    <div className="overflow-x-auto">
                        <table className="min-w-full divide-y divide-slate-100 text-[13.5px]">
                            <thead className="bg-slate-50/70 text-left text-[11.5px] font-semibold tracking-wider text-slate-500 uppercase">
                                <tr>
                                    <th className="px-5 py-3">Kode</th>
                                    <th className="px-5 py-3">Nama Departemen</th>
                                    <th className="px-5 py-3 text-center">Jabatan</th>
                                    <th className="px-5 py-3 text-center">Karyawan</th>
                                    <th className="px-5 py-3">Status</th>
                                    {canManage && <th className="px-5 py-3 text-right">Aksi</th>}
                                </tr>
                            </thead>
                            <tbody className="divide-y divide-slate-100 bg-white">
                                {departments.data.map((dept) => (
                                    <tr key={dept.id} className="hover:bg-slate-50/60">
                                        <td className="px-5 py-3.5 font-mono text-[12.5px] font-medium text-slate-700">
                                            {dept.code}
                                        </td>
                                        <td className="px-5 py-3.5">
                                            <p className="font-semibold text-slate-900">{dept.name}</p>
                                            {dept.description && (
                                                <p className="text-[12px] text-slate-500">{dept.description}</p>
                                            )}
                                        </td>
                                        <td className="px-5 py-3.5 text-center tabular-nums text-slate-700">
                                            {dept.positions_count ?? 0}
                                        </td>
                                        <td className="px-5 py-3.5 text-center tabular-nums text-slate-700">
                                            {dept.employees_count ?? 0}
                                        </td>
                                        <td className="px-5 py-3.5">
                                            <Badge tone={dept.is_active ? 'success' : 'neutral'}>
                                                {dept.is_active ? 'Aktif' : 'Nonaktif'}
                                            </Badge>
                                        </td>
                                        {canManage && (
                                            <td className="px-5 py-3.5 text-right whitespace-nowrap">
                                                <div className="inline-flex gap-1">
                                                    <button
                                                        type="button"
                                                        onClick={() => openEdit(dept)}
                                                        className="rounded-lg p-1.5 text-slate-500 hover:bg-slate-100 hover:text-slate-800"
                                                    >
                                                        <Pencil className="h-4 w-4" />
                                                    </button>
                                                    <button
                                                        type="button"
                                                        onClick={() => handleDelete(dept)}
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
                <Pagination links={departments.links} from={departments.from} to={departments.to} total={departments.total} />
            </Card>

            <Modal
                open={modalOpen}
                onClose={() => setModalOpen(false)}
                title={editing ? 'Ubah Departemen' : 'Tambah Departemen'}
            >
                <form onSubmit={handleSubmit} className="space-y-4">
                    <div className="grid grid-cols-1 gap-4 sm:grid-cols-3">
                        <Field label="Kode" error={errors.code} required>
                            <input
                                value={data.code}
                                onChange={(e) => setData('code', e.target.value.toUpperCase())}
                                placeholder="OPS"
                                className={`${inputClass} font-mono`}
                            />
                        </Field>
                        <div className="sm:col-span-2">
                            <Field label="Nama Departemen" error={errors.name} required>
                                <input
                                    value={data.name}
                                    onChange={(e) => setData('name', e.target.value)}
                                    className={inputClass}
                                />
                            </Field>
                        </div>
                    </div>
                    <Field label="Deskripsi" error={errors.description}>
                        <textarea
                            rows={2}
                            value={data.description}
                            onChange={(e) => setData('description', e.target.value)}
                            className={inputClass}
                        />
                    </Field>
                    <label className="flex items-center gap-2 text-[13px] text-slate-700">
                        <input
                            type="checkbox"
                            checked={data.is_active}
                            onChange={(e) => setData('is_active', e.target.checked)}
                            className="h-4 w-4 rounded border-slate-300 text-[#0d9488]"
                        />
                        Departemen aktif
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
