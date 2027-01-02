import React, { useState } from 'react';
import { router, useForm, usePage } from '@inertiajs/react';
import { MapPin, Pencil, Plus, Search, Trash2 } from 'lucide-react';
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
import type { Paginated, Region, SharedProps, Site } from '@/types';
import { confirmDelete } from '@/lib/swal';

export default function Sites({
    sites,
    regions,
    supervisors,
    filters,
}: {
    sites: Paginated<Site>;
    regions: Array<Region & { office?: { id: number; name: string } }>;
    supervisors: Array<{ id: number; name: string; email: string }>;
    filters: { search: string; region_id: number | null };
}) {
    const canManage = usePage<SharedProps>().props.auth.user?.permissions.can_manage_organization;
    const [search, setSearch] = useState(filters.search);
    const [regionFilter, setRegionFilter] = useState(filters.region_id ? String(filters.region_id) : '');
    const [modalOpen, setModalOpen] = useState(false);
    const [editing, setEditing] = useState<Site | null>(null);

    const { data, setData, post, put, processing, errors, reset, clearErrors } = useForm({
        region_id: '',
        code: '',
        name: '',
        address: '',
        latitude: '',
        longitude: '',
        attendance_radius_meters: '150',
        schedule_type: 'non_shift' as 'shift' | 'non_shift',
        supervisor_user_id: '',
        is_active: true,
    });

    const openCreate = () => {
        clearErrors();
        setEditing(null);
        reset();
        setData((prev) => ({ ...prev, attendance_radius_meters: '150', schedule_type: 'non_shift' }));
        setModalOpen(true);
    };

    const openEdit = (site: Site) => {
        clearErrors();
        setEditing(site);
        setData({
            region_id: String(site.region_id),
            code: site.code,
            name: site.name,
            address: site.address,
            latitude: String(site.latitude),
            longitude: String(site.longitude),
            attendance_radius_meters: String(site.attendance_radius_meters),
            schedule_type: site.schedule_type ?? 'non_shift',
            supervisor_user_id: site.supervisor_user_id ? String(site.supervisor_user_id) : '',
            is_active: site.is_active,
        });
        setModalOpen(true);
    };

    const handleSubmit = (e: React.FormEvent) => {
        e.preventDefault();
        if (editing) {
            put(route('sites.update', editing.id), { onSuccess: () => setModalOpen(false) });
        } else {
            post(route('sites.store'), { onSuccess: () => setModalOpen(false) });
        }
    };

    const handleDelete = async (site: Site) => {
        const ok = await confirmDelete({
            itemName: site.name,
            actionLabel: 'Nonaktifkan site',
            text: 'Site akan dinonaktifkan dari daftar aktif, sementara riwayat absensi & penempatan tetap tersimpan.',
            confirmText: 'Ya, Nonaktifkan',
        });
        if (ok) {
            router.delete(route('sites.destroy', site.id));
        }
    };

    const applyFilter = (e: React.FormEvent) => {
        e.preventDefault();
        router.get(
            route('sites.index'),
            { search: search || undefined, region_id: regionFilter || undefined },
            { preserveState: true, replace: true },
        );
    };

    return (
        <AppLayout
            title="Master Site & Lokasi"
            subtitle="Titik koordinat GPS, radius absensi (meter), dan supervisor penanggung jawab per site."
            actions={
                canManage ? (
                    <Button size="sm" onClick={openCreate}>
                        <Plus className="h-4 w-4" />
                        Tambah Site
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
                                placeholder="Cari kode, nama, atau alamat site..."
                                className={`${inputClass} pl-9`}
                            />
                        </div>
                        <select
                            value={regionFilter}
                            onChange={(e) => setRegionFilter(e.target.value)}
                            className={`${inputClass} sm:w-64`}
                        >
                            <option value="">Semua Wilayah</option>
                            {regions.map((r) => (
                                <option key={r.id} value={r.id}>
                                    {r.name}
                                </option>
                            ))}
                        </select>
                        <Button type="submit" variant="secondary" size="sm">
                            Terapkan
                        </Button>
                    </form>
                </div>

                {sites.data.length === 0 ? (
                    <EmptyState
                        icon={MapPin}
                        title="Tidak ada site ditemukan"
                        description="Belum ada lokasi site dalam filter atau cakupan akses Anda."
                    />
                ) : (
                    <div className="overflow-x-auto">
                        <table className="min-w-full divide-y divide-slate-100 text-[13px]">
                            <thead className="bg-slate-50/70 text-left text-[11.5px] font-semibold tracking-wider text-slate-500 uppercase">
                                <tr>
                                    <th className="px-5 py-3">Site</th>
                                    <th className="px-5 py-3">Wilayah / Kantor</th>
                                    <th className="px-5 py-3">Koordinat GPS</th>
                                    <th className="px-5 py-3 text-center">Radius</th>
                                    <th className="px-5 py-3 text-center">Pola Jadwal</th>
                                    <th className="px-5 py-3">Supervisor</th>
                                    <th className="px-5 py-3 text-center">Karyawan</th>
                                    <th className="px-5 py-3">Status</th>
                                    {canManage && <th className="px-5 py-3 text-right">Aksi</th>}
                                </tr>
                            </thead>
                            <tbody className="divide-y divide-slate-100 bg-white">
                                {sites.data.map((site) => (
                                    <tr key={site.id} className="hover:bg-slate-50/60">
                                        <td className="px-5 py-3.5">
                                            <p className="font-semibold text-slate-900">{site.name}</p>
                                            <p className="text-[11.5px] text-slate-500">
                                                <span className="font-mono">{site.code}</span> · {site.address}
                                            </p>
                                        </td>
                                        <td className="px-5 py-3.5 text-slate-600">
                                            <p className="font-medium text-slate-800">{site.region?.name ?? '—'}</p>
                                            <p className="text-[11.5px] text-slate-400">
                                                {site.region?.office?.name ?? ''}
                                            </p>
                                        </td>
                                        <td className="px-5 py-3.5 font-mono text-[12px] text-slate-600 tabular-nums whitespace-nowrap">
                                            {site.latitude}, {site.longitude}
                                        </td>
                                        <td className="px-5 py-3.5 text-center whitespace-nowrap">
                                            <Badge tone="info">{site.attendance_radius_meters} m</Badge>
                                        </td>
                                        <td className="px-5 py-3.5 text-center whitespace-nowrap">
                                            <Badge tone={site.schedule_type === 'shift' ? 'brand' : 'neutral'}>
                                                {site.schedule_type === 'shift' ? 'Shift' : 'Non-Shift'}
                                            </Badge>
                                        </td>
                                        <td className="px-5 py-3.5 text-slate-600">
                                            {site.supervisor ? site.supervisor.name : <span className="text-slate-400">—</span>}
                                        </td>
                                        <td className="px-5 py-3.5 text-center tabular-nums text-slate-700">
                                            {site.active_placements_count ?? 0}
                                        </td>
                                        <td className="px-5 py-3.5">
                                            <Badge tone={site.is_active ? 'success' : 'neutral'}>
                                                {site.is_active ? 'Aktif' : 'Nonaktif'}
                                            </Badge>
                                        </td>
                                        {canManage && (
                                            <td className="px-5 py-3.5 text-right whitespace-nowrap">
                                                <div className="inline-flex gap-1">
                                                    <button
                                                        type="button"
                                                        onClick={() => openEdit(site)}
                                                        className="rounded-lg p-1.5 text-slate-500 hover:bg-slate-100 hover:text-slate-800"
                                                    >
                                                        <Pencil className="h-4 w-4" />
                                                    </button>
                                                    <button
                                                        type="button"
                                                        onClick={() => handleDelete(site)}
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
                <Pagination links={sites.links} from={sites.from} to={sites.to} total={sites.total} />
            </Card>

            <Modal
                open={modalOpen}
                onClose={() => setModalOpen(false)}
                title={editing ? 'Ubah Data Site' : 'Tambah Site Baru'}
                description="Koordinat GPS dan radius akan dipakai sebagai acuan geofencing pada tahap absensi."
                maxWidth="xl"
            >
                <form onSubmit={handleSubmit} className="space-y-4">
                    <Field label="Wilayah" error={errors.region_id} required>
                        <select
                            value={data.region_id}
                            onChange={(e) => setData('region_id', e.target.value)}
                            className={inputClass}
                        >
                            <option value="">— Pilih Wilayah —</option>
                            {regions.map((r) => (
                                <option key={r.id} value={r.id}>
                                    {r.name} ({r.office?.name ?? ''})
                                </option>
                            ))}
                        </select>
                    </Field>

                    <div className="grid grid-cols-1 gap-4 sm:grid-cols-3">
                        <Field label="Kode Site" error={errors.code} required>
                            <input
                                value={data.code}
                                onChange={(e) => setData('code', e.target.value.toUpperCase())}
                                placeholder="SITE-JKT01"
                                className={`${inputClass} font-mono`}
                            />
                        </Field>
                        <div className="sm:col-span-2">
                            <Field label="Nama Site" error={errors.name} required>
                                <input
                                    value={data.name}
                                    onChange={(e) => setData('name', e.target.value)}
                                    placeholder="Site Logistik Tanjung Priok"
                                    className={inputClass}
                                />
                            </Field>
                        </div>
                    </div>

                    <Field label="Alamat Lengkap" error={errors.address} required>
                        <textarea
                            rows={2}
                            value={data.address}
                            onChange={(e) => setData('address', e.target.value)}
                            className={inputClass}
                        />
                    </Field>

                    <div className="grid grid-cols-1 gap-4 sm:grid-cols-3">
                        <Field label="Latitude" error={errors.latitude} required>
                            <input
                                type="number"
                                step="any"
                                value={data.latitude}
                                onChange={(e) => setData('latitude', e.target.value)}
                                placeholder="-6.1025"
                                className={`${inputClass} font-mono`}
                            />
                        </Field>
                        <Field label="Longitude" error={errors.longitude} required>
                            <input
                                type="number"
                                step="any"
                                value={data.longitude}
                                onChange={(e) => setData('longitude', e.target.value)}
                                placeholder="106.8832"
                                className={`${inputClass} font-mono`}
                            />
                        </Field>
                        <Field label="Radius Absensi (meter)" error={errors.attendance_radius_meters} required>
                            <input
                                type="number"
                                min={10}
                                value={data.attendance_radius_meters}
                                onChange={(e) => setData('attendance_radius_meters', e.target.value)}
                                className={`${inputClass} font-mono`}
                            />
                        </Field>
                    </div>

                    <Field
                        label="Pola Jadwal Kerja Site"
                        error={errors.schedule_type}
                        hint="Pilih Shift untuk terminal dengan roster bergilir, atau Non-Shift untuk jam kerja reguler."
                        required
                    >
                        <select
                            value={data.schedule_type}
                            onChange={(e) => setData('schedule_type', e.target.value as 'shift' | 'non_shift')}
                            className={inputClass}
                        >
                            <option value="non_shift">Non-Shift (Jam Kerja Reguler)</option>
                            <option value="shift">Shift (Roster Bergilir)</option>
                        </select>
                    </Field>

                    <Field
                        label="Supervisor Penanggung Jawab"
                        error={errors.supervisor_user_id}
                        hint="Supervisor yang dipilih otomatis mendapat akses ke site ini."
                    >
                        <select
                            value={data.supervisor_user_id}
                            onChange={(e) => setData('supervisor_user_id', e.target.value)}
                            className={inputClass}
                        >
                            <option value="">— Belum Ditentukan —</option>
                            {supervisors.map((s) => (
                                <option key={s.id} value={s.id}>
                                    {s.name} ({s.email})
                                </option>
                            ))}
                        </select>
                    </Field>

                    <label className="flex items-center gap-2 text-[13px] text-slate-700">
                        <input
                            type="checkbox"
                            checked={data.is_active}
                            onChange={(e) => setData('is_active', e.target.checked)}
                            className="h-4 w-4 rounded border-slate-300 text-[#0d9488]"
                        />
                        Site berstatus aktif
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
