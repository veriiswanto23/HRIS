import React, { useState } from 'react';
import { router, useForm, usePage } from '@inertiajs/react';
import { GitBranch, Pencil, Plus, Search, Trash2 } from 'lucide-react';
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
import type { Office, Paginated, Region, SharedProps } from '@/types';
import { confirmDelete } from '@/lib/swal';

export default function Regions({
    regions,
    offices,
    filters,
}: {
    regions: Paginated<Region>;
    offices: Office[];
    filters: { search: string; office_id: number | null };
}) {
    const canManage = usePage<SharedProps>().props.auth.user?.permissions.can_manage_organization;
    const [search, setSearch] = useState(filters.search);
    const [officeFilter, setOfficeFilter] = useState<string>(filters.office_id ? String(filters.office_id) : '');
    const [modalOpen, setModalOpen] = useState(false);
    const [editing, setEditing] = useState<Region | null>(null);

    const { data, setData, post, put, processing, errors, reset, clearErrors } = useForm({
        office_id: '',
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

    const openEdit = (region: Region) => {
        clearErrors();
        setEditing(region);
        setData({
            office_id: String(region.office_id),
            code: region.code,
            name: region.name,
            description: region.description ?? '',
            is_active: region.is_active,
        });
        setModalOpen(true);
    };

    const handleSubmit = (e: React.FormEvent) => {
        e.preventDefault();
        if (editing) {
            put(route('regions.update', editing.id), { onSuccess: () => setModalOpen(false) });
        } else {
            post(route('regions.store'), { onSuccess: () => setModalOpen(false) });
        }
    };

    const handleDelete = async (region: Region) => {
        const ok = await confirmDelete({
            itemName: region.name,
            actionLabel: 'Nonaktifkan wilayah',
            text: 'Wilayah akan dinonaktifkan dari daftar aktif, sementara riwayat penempatan tetap aman.',
            confirmText: 'Ya, Nonaktifkan',
        });
        if (ok) {
            router.delete(route('regions.destroy', region.id));
        }
    };

    const applyFilter = (e: React.FormEvent) => {
        e.preventDefault();
        router.get(
            route('regions.index'),
            { search: search || undefined, office_id: officeFilter || undefined },
            { preserveState: true, replace: true },
        );
    };

    return (
        <AppLayout
            title="Master Wilayah"
            subtitle="Setiap wilayah wajib terhubung ke satu kantor induk."
            actions={
                canManage ? (
                    <Button size="sm" onClick={openCreate}>
                        <Plus className="h-4 w-4" />
                        Tambah Wilayah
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
                                placeholder="Cari kode atau nama wilayah..."
                                className={`${inputClass} pl-9`}
                            />
                        </div>
                        <select
                            value={officeFilter}
                            onChange={(e) => setOfficeFilter(e.target.value)}
                            className={`${inputClass} sm:w-60`}
                        >
                            <option value="">Semua Kantor</option>
                            {offices.map((o) => (
                                <option key={o.id} value={o.id}>
                                    {o.name}
                                </option>
                            ))}
                        </select>
                        <Button type="submit" variant="secondary" size="sm">
                            Terapkan
                        </Button>
                    </form>
                </div>

                {regions.data.length === 0 ? (
                    <EmptyState
                        icon={GitBranch}
                        title="Tidak ada wilayah ditemukan"
                        description="Belum ada wilayah operasional dalam filter atau cakupan akses Anda."
                    />
                ) : (
                    <div className="overflow-x-auto">
                        <table className="min-w-full divide-y divide-slate-100 text-[13.5px]">
                            <thead className="bg-slate-50/70 text-left text-[11.5px] font-semibold tracking-wider text-slate-500 uppercase">
                                <tr>
                                    <th className="px-5 py-3">Kode</th>
                                    <th className="px-5 py-3">Nama Wilayah</th>
                                    <th className="px-5 py-3">Kantor Induk</th>
                                    <th className="px-5 py-3 text-center">Site</th>
                                    <th className="px-5 py-3 text-center">Karyawan Aktif</th>
                                    <th className="px-5 py-3">Status</th>
                                    {canManage && <th className="px-5 py-3 text-right">Aksi</th>}
                                </tr>
                            </thead>
                            <tbody className="divide-y divide-slate-100 bg-white">
                                {regions.data.map((region) => (
                                    <tr key={region.id} className="hover:bg-slate-50/60">
                                        <td className="px-5 py-3.5 font-mono text-[12.5px] font-medium text-slate-700">
                                            {region.code}
                                        </td>
                                        <td className="px-5 py-3.5">
                                            <p className="font-semibold text-slate-900">{region.name}</p>
                                            {region.description && (
                                                <p className="text-[12px] text-slate-500">{region.description}</p>
                                            )}
                                        </td>
                                        <td className="px-5 py-3.5 text-slate-600">{region.office?.name ?? '—'}</td>
                                        <td className="px-5 py-3.5 text-center tabular-nums text-slate-700">
                                            {region.sites_count ?? 0}
                                        </td>
                                        <td className="px-5 py-3.5 text-center tabular-nums text-slate-700">
                                            {region.active_placements_count ?? 0}
                                        </td>
                                        <td className="px-5 py-3.5">
                                            <Badge tone={region.is_active ? 'success' : 'neutral'}>
                                                {region.is_active ? 'Aktif' : 'Nonaktif'}
                                            </Badge>
                                        </td>
                                        {canManage && (
                                            <td className="px-5 py-3.5 text-right whitespace-nowrap">
                                                <div className="inline-flex gap-1">
                                                    <button
                                                        type="button"
                                                        onClick={() => openEdit(region)}
                                                        className="rounded-lg p-1.5 text-slate-500 hover:bg-slate-100 hover:text-slate-800"
                                                    >
                                                        <Pencil className="h-4 w-4" />
                                                    </button>
                                                    <button
                                                        type="button"
                                                        onClick={() => handleDelete(region)}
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
                <Pagination links={regions.links} from={regions.from} to={regions.to} total={regions.total} />
            </Card>

            <Modal
                open={modalOpen}
                onClose={() => setModalOpen(false)}
                title={editing ? 'Ubah Data Wilayah' : 'Tambah Wilayah Baru'}
            >
                <form onSubmit={handleSubmit} className="space-y-4">
                    <Field label="Kantor Induk" error={errors.office_id} required>
                        <select
                            value={data.office_id}
                            onChange={(e) => setData('office_id', e.target.value)}
                            className={inputClass}
                        >
                            <option value="">— Pilih Kantor —</option>
                            {offices.map((o) => (
                                <option key={o.id} value={o.id}>
                                    {o.code} — {o.name}
                                </option>
                            ))}
                        </select>
                    </Field>
                    <div className="grid grid-cols-1 gap-4 sm:grid-cols-3">
                        <Field label="Kode" error={errors.code} required>
                            <input
                                value={data.code}
                                onChange={(e) => setData('code', e.target.value.toUpperCase())}
                                placeholder="WIL-JATIM"
                                className={`${inputClass} font-mono`}
                            />
                        </Field>
                        <div className="sm:col-span-2">
                            <Field label="Nama Wilayah" error={errors.name} required>
                                <input
                                    value={data.name}
                                    onChange={(e) => setData('name', e.target.value)}
                                    placeholder="Jawa Timur"
                                    className={inputClass}
                                />
                            </Field>
                        </div>
                    </div>
                    <Field label="Keterangan" error={errors.description}>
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
                        Wilayah berstatus aktif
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
