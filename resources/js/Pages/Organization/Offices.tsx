import React, { useState } from 'react';
import { router, useForm, usePage } from '@inertiajs/react';
import { Building2, Pencil, Plus, Search, Trash2 } from 'lucide-react';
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
import type { Office, Paginated, SharedProps } from '@/types';
import { confirmDelete } from '@/lib/swal';

export default function Offices({
    offices,
    filters,
}: {
    offices: Paginated<Office>;
    filters: { search: string };
}) {
    const canManage = usePage<SharedProps>().props.auth.user?.permissions.can_manage_organization;
    const [search, setSearch] = useState(filters.search);
    const [modalOpen, setModalOpen] = useState(false);
    const [editing, setEditing] = useState<Office | null>(null);

    const { data, setData, post, put, processing, errors, reset, clearErrors } = useForm({
        code: '',
        name: '',
        address: '',
        phone: '',
        is_active: true,
    });

    const openCreate = () => {
        clearErrors();
        setEditing(null);
        reset();
        setModalOpen(true);
    };

    const openEdit = (office: Office) => {
        clearErrors();
        setEditing(office);
        setData({
            code: office.code,
            name: office.name,
            address: office.address ?? '',
            phone: office.phone ?? '',
            is_active: office.is_active,
        });
        setModalOpen(true);
    };

    const handleSubmit = (e: React.FormEvent) => {
        e.preventDefault();
        if (editing) {
            put(route('offices.update', editing.id), {
                onSuccess: () => setModalOpen(false),
            });
        } else {
            post(route('offices.store'), {
                onSuccess: () => setModalOpen(false),
            });
        }
    };

    const handleDelete = async (office: Office) => {
        const ok = await confirmDelete({
            itemName: office.name,
            actionLabel: 'Nonaktifkan kantor',
            text: 'Kantor akan dinonaktifkan dari pilihan aktif, sementara riwayat data tetap tersimpan.',
            confirmText: 'Ya, Nonaktifkan',
        });
        if (ok) {
            router.delete(route('offices.destroy', office.id));
        }
    };

    const handleSearch = (e: React.FormEvent) => {
        e.preventDefault();
        router.get(route('offices.index'), { search: search || undefined }, { preserveState: true, replace: true });
    };

    return (
        <AppLayout
            title="Master Kantor"
            subtitle="Daftar kantor induk yang membawahi wilayah dan site operasional."
            actions={
                canManage ? (
                    <Button size="sm" onClick={openCreate}>
                        <Plus className="h-4 w-4" />
                        Tambah Kantor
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
                                placeholder="Cari kode atau nama kantor..."
                                className={`${inputClass} pl-9`}
                            />
                        </div>
                        <Button type="submit" variant="secondary" size="sm">
                            Cari
                        </Button>
                    </form>
                </div>

                {offices.data.length === 0 ? (
                    <EmptyState
                        icon={Building2}
                        title="Belum ada data kantor"
                        description="Tambahkan kantor induk perusahaan untuk mulai membentuk struktur wilayah dan site."
                    />
                ) : (
                    <div className="overflow-x-auto">
                        <table className="min-w-full divide-y divide-slate-100 text-[13.5px]">
                            <thead className="bg-slate-50/70 text-left text-[11.5px] font-semibold tracking-wider text-slate-500 uppercase">
                                <tr>
                                    <th className="px-5 py-3">Kode</th>
                                    <th className="px-5 py-3">Nama Kantor</th>
                                    <th className="px-5 py-3">Alamat</th>
                                    <th className="px-5 py-3 text-center">Wilayah</th>
                                    <th className="px-5 py-3 text-center">Karyawan Aktif</th>
                                    <th className="px-5 py-3">Status</th>
                                    {canManage && <th className="px-5 py-3 text-right">Aksi</th>}
                                </tr>
                            </thead>
                            <tbody className="divide-y divide-slate-100 bg-white">
                                {offices.data.map((office) => (
                                    <tr key={office.id} className="hover:bg-slate-50/60">
                                        <td className="px-5 py-3.5 font-mono text-[12.5px] font-medium text-slate-700">
                                            {office.code}
                                        </td>
                                        <td className="px-5 py-3.5 font-semibold text-slate-900">{office.name}</td>
                                        <td className="max-w-xs px-5 py-3.5 text-slate-600">
                                            <p className="truncate">{office.address || '—'}</p>
                                            {office.phone && <p className="text-[12px] text-slate-400">{office.phone}</p>}
                                        </td>
                                        <td className="px-5 py-3.5 text-center tabular-nums text-slate-700">
                                            {office.regions_count ?? 0}
                                        </td>
                                        <td className="px-5 py-3.5 text-center tabular-nums text-slate-700">
                                            {office.active_placements_count ?? 0}
                                        </td>
                                        <td className="px-5 py-3.5">
                                            <Badge tone={office.is_active ? 'success' : 'neutral'}>
                                                {office.is_active ? 'Aktif' : 'Nonaktif'}
                                            </Badge>
                                        </td>
                                        {canManage && (
                                            <td className="px-5 py-3.5 text-right whitespace-nowrap">
                                                <div className="inline-flex gap-1">
                                                    <button
                                                        type="button"
                                                        onClick={() => openEdit(office)}
                                                        className="rounded-lg p-1.5 text-slate-500 hover:bg-slate-100 hover:text-slate-800"
                                                        title="Ubah"
                                                    >
                                                        <Pencil className="h-4 w-4" />
                                                    </button>
                                                    <button
                                                        type="button"
                                                        onClick={() => handleDelete(office)}
                                                        className="rounded-lg p-1.5 text-slate-500 hover:bg-rose-50 hover:text-rose-600"
                                                        title="Nonaktifkan"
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
                <Pagination links={offices.links} from={offices.from} to={offices.to} total={offices.total} />
            </Card>

            <Modal
                open={modalOpen}
                onClose={() => setModalOpen(false)}
                title={editing ? 'Ubah Data Kantor' : 'Tambah Kantor Baru'}
                description="Pastikan kode kantor unik di seluruh perusahaan."
            >
                <form onSubmit={handleSubmit} className="space-y-4">
                    <div className="grid grid-cols-1 gap-4 sm:grid-cols-3">
                        <Field label="Kode" error={errors.code} required>
                            <input
                                value={data.code}
                                onChange={(e) => setData('code', e.target.value.toUpperCase())}
                                placeholder="KTR-JKT"
                                className={`${inputClass} font-mono`}
                            />
                        </Field>
                        <div className="sm:col-span-2">
                            <Field label="Nama Kantor" error={errors.name} required>
                                <input
                                    value={data.name}
                                    onChange={(e) => setData('name', e.target.value)}
                                    placeholder="Kantor Pusat Jakarta"
                                    className={inputClass}
                                />
                            </Field>
                        </div>
                    </div>
                    <Field label="Alamat" error={errors.address}>
                        <textarea
                            rows={2}
                            value={data.address}
                            onChange={(e) => setData('address', e.target.value)}
                            className={inputClass}
                        />
                    </Field>
                    <Field label="Telepon" error={errors.phone}>
                        <input
                            value={data.phone}
                            onChange={(e) => setData('phone', e.target.value)}
                            placeholder="021-xxxxxxx"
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
                        Kantor berstatus aktif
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
