import React, { useMemo, useState } from 'react';
import { Link, router, usePage } from '@inertiajs/react';
import { ArrowRight, MapPin, Plus, RotateCcw, Search, Users } from 'lucide-react';
import AppLayout from '@/Layouts/AppLayout';
import {
    Badge,
    Button,
    Card,
    EmptyState,
    Pagination,
    inputClass,
} from '@/Components/UI';
import { employeeStatusTone, formatDateId } from '@/lib/format';
import type { Employee, Paginated, SelectOption, SharedProps } from '@/types';

interface FilterProps {
    search: string;
    office_id: number | null;
    region_id: number | null;
    site_id: number | null;
    status: string;
    unplaced: boolean;
}

export default function EmployeesIndex({
    employees,
    filters,
    options,
}: {
    employees: Paginated<Employee>;
    filters: FilterProps;
    options: {
        offices: Array<{ id: number; code: string; name: string }>;
        regions: Array<{ id: number; office_id: number; code: string; name: string }>;
        sites: Array<{ id: number; region_id: number; code: string; name: string }>;
        statuses: SelectOption[];
    };
}) {
    const user = usePage<SharedProps>().props.auth.user;
    const canManage = user?.permissions.can_manage_employees;
    const isGlobal = user?.permissions.has_global_visibility;

    const [search, setSearch] = useState(filters.search);
    const [officeId, setOfficeId] = useState(filters.office_id ? String(filters.office_id) : '');
    const [regionId, setRegionId] = useState(filters.region_id ? String(filters.region_id) : '');
    const [siteId, setSiteId] = useState(filters.site_id ? String(filters.site_id) : '');
    const [status, setStatus] = useState(filters.status);
    const [unplaced, setUnplaced] = useState(filters.unplaced);

    const filteredRegions = useMemo(() => {
        if (!officeId) return options.regions;
        return options.regions.filter((r) => String(r.office_id) === officeId);
    }, [officeId, options.regions]);

    const filteredSites = useMemo(() => {
        if (!regionId) {
            if (!officeId) return options.sites;
            const allowedRegionIds = new Set(filteredRegions.map((r) => r.id));
            return options.sites.filter((s) => allowedRegionIds.has(s.region_id));
        }
        return options.sites.filter((s) => String(s.region_id) === regionId);
    }, [officeId, regionId, filteredRegions, options.sites]);

    const applyFilters = (e?: React.FormEvent) => {
        e?.preventDefault();
        router.get(
            route('employees.index'),
            {
                search: search || undefined,
                office_id: officeId || undefined,
                region_id: regionId || undefined,
                site_id: siteId || undefined,
                status: status || undefined,
                unplaced: unplaced ? 1 : undefined,
            },
            { preserveState: true, replace: true },
        );
    };

    const resetFilters = () => {
        setSearch('');
        setOfficeId('');
        setRegionId('');
        setSiteId('');
        setStatus('');
        setUnplaced(false);
        router.get(route('employees.index'), {}, { preserveState: true, replace: true });
    };

    return (
        <AppLayout
            title="Data Karyawan"
            subtitle={
                isGlobal
                    ? 'Seluruh data karyawan lintas kantor, wilayah, dan site.'
                    : 'Menampilkan hanya karyawan di wilayah/site tanggung jawab Anda.'
            }
            actions={
                canManage ? (
                    <Link href={route('employees.create')}>
                        <Button size="sm">
                            <Plus className="h-4 w-4" />
                            Tambah Karyawan
                        </Button>
                    </Link>
                ) : undefined
            }
        >
            <Card>
                {/* Filter Bar */}
                <form onSubmit={applyFilters} className="space-y-3 border-b border-slate-100 p-4">
                    <div className="grid grid-cols-1 gap-2.5 sm:grid-cols-2 lg:grid-cols-6">
                        <div className="relative lg:col-span-2">
                            <Search className="absolute top-1/2 left-3 h-4 w-4 -translate-y-1/2 text-slate-400" />
                            <input
                                type="text"
                                value={search}
                                onChange={(e) => setSearch(e.target.value)}
                                placeholder="Cari NIK karyawan, nama, email, atau HP..."
                                className={`${inputClass} pl-9`}
                            />
                        </div>

                        {isGlobal && (
                            <select
                                value={officeId}
                                onChange={(e) => {
                                    setOfficeId(e.target.value);
                                    setRegionId('');
                                    setSiteId('');
                                }}
                                className={inputClass}
                            >
                                <option value="">Semua Kantor</option>
                                {options.offices.map((o) => (
                                    <option key={o.id} value={o.id}>
                                        {o.name}
                                    </option>
                                ))}
                            </select>
                        )}

                        <select
                            value={regionId}
                            onChange={(e) => {
                                setRegionId(e.target.value);
                                setSiteId('');
                            }}
                            className={inputClass}
                        >
                            <option value="">Semua Wilayah</option>
                            {filteredRegions.map((r) => (
                                <option key={r.id} value={r.id}>
                                    {r.name}
                                </option>
                            ))}
                        </select>

                        <select
                            value={siteId}
                            onChange={(e) => setSiteId(e.target.value)}
                            className={inputClass}
                        >
                            <option value="">Semua Site</option>
                            {filteredSites.map((s) => (
                                <option key={s.id} value={s.id}>
                                    {s.name}
                                </option>
                            ))}
                        </select>

                        <select value={status} onChange={(e) => setStatus(e.target.value)} className={inputClass}>
                            <option value="">Semua Status</option>
                            {options.statuses.map((st) => (
                                <option key={st.value} value={st.value}>
                                    {st.label}
                                </option>
                            ))}
                        </select>
                    </div>

                    <div className="flex flex-wrap items-center justify-between gap-2">
                        <div>
                            {isGlobal && (
                                <label className="inline-flex items-center gap-2 text-[12.5px] text-slate-600 select-none">
                                    <input
                                        type="checkbox"
                                        checked={unplaced}
                                        onChange={(e) => setUnplaced(e.target.checked)}
                                        className="h-4 w-4 rounded border-slate-300 text-[#0d9488]"
                                    />
                                    Tampilkan hanya karyawan belum ditempatkan
                                </label>
                            )}
                        </div>
                        <div className="flex items-center gap-2">
                            <Button type="button" variant="ghost" size="sm" onClick={resetFilters}>
                                <RotateCcw className="h-3.5 w-3.5" />
                                Reset
                            </Button>
                            <Button type="submit" variant="secondary" size="sm">
                                Terapkan Filter
                            </Button>
                        </div>
                    </div>
                </form>

                {employees.data.length === 0 ? (
                    <EmptyState
                        icon={Users}
                        title="Tidak ada karyawan ditemukan"
                        description="Coba ubah kata kunci pencarian atau reset filter yang aktif."
                    />
                ) : (
                    <>
                        {/* Desktop Table */}
                        <div className="hidden overflow-x-auto md:block">
                            <table className="min-w-full divide-y divide-slate-100 text-[13px]">
                                <thead className="bg-slate-50/70 text-left text-[11.5px] font-semibold tracking-wider text-slate-500 uppercase">
                                    <tr>
                                        <th className="px-5 py-3">Karyawan</th>
                                        <th className="px-5 py-3">Jabatan &amp; Departemen</th>
                                        <th className="px-5 py-3">Penempatan Aktif</th>
                                        <th className="px-5 py-3">Kontrak</th>
                                        <th className="px-5 py-3">Status</th>
                                        <th className="px-5 py-3 text-right">Detail</th>
                                    </tr>
                                </thead>
                                <tbody className="divide-y divide-slate-100 bg-white">
                                    {employees.data.map((emp) => (
                                        <tr key={emp.id} className="hover:bg-slate-50/60">
                                            <td className="px-5 py-3.5">
                                                <Link
                                                    href={route('employees.show', emp.id)}
                                                    className="font-semibold text-slate-900 hover:text-[#0f766e]"
                                                >
                                                    {emp.full_name}
                                                </Link>
                                                <p className="font-mono text-[11.5px] text-slate-500">
                                                    {emp.employee_number}
                                                </p>
                                            </td>
                                            <td className="px-5 py-3.5">
                                                <p className="font-medium text-slate-800">{emp.position?.name ?? '—'}</p>
                                                <p className="text-[12px] text-slate-500">{emp.department?.name ?? '—'}</p>
                                            </td>
                                            <td className="px-5 py-3.5">
                                                {emp.active_placement ? (
                                                    <div>
                                                        <p className="flex items-center gap-1 font-medium text-slate-800">
                                                            <MapPin className="h-3.5 w-3.5 text-[#0d9488]" />
                                                            {emp.active_placement.site_name ?? emp.active_placement.office_name}
                                                        </p>
                                                        <p className="text-[11.5px] text-slate-500">
                                                            {emp.active_placement.region_name}
                                                        </p>
                                                    </div>
                                                ) : (
                                                    <Badge tone="danger">Belum ditempatkan</Badge>
                                                )}
                                            </td>
                                            <td className="px-5 py-3.5 whitespace-nowrap">
                                                <Badge tone={emp.contract_type === 'PKWTT' ? 'brand' : 'info'}>
                                                    {emp.contract_type}
                                                </Badge>
                                                <p className="mt-1 text-[11.5px] text-slate-500 tabular-nums">
                                                    {emp.contract_end_date
                                                        ? `s.d. ${formatDateId(emp.contract_end_date)}`
                                                        : 'Tetap'}
                                                </p>
                                            </td>
                                            <td className="px-5 py-3.5 whitespace-nowrap">
                                                <Badge tone={employeeStatusTone(emp.status)}>
                                                    {emp.status_label}
                                                </Badge>
                                            </td>
                                            <td className="px-5 py-3.5 text-right whitespace-nowrap">
                                                <Link
                                                    href={route('employees.show', emp.id)}
                                                    className="inline-flex items-center gap-1 text-[12.5px] font-medium text-[#0f766e] hover:underline"
                                                >
                                                    Lihat
                                                    <ArrowRight className="h-3.5 w-3.5" />
                                                </Link>
                                            </td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>

                        {/* Mobile Card List */}
                        <div className="divide-y divide-slate-100 md:hidden">
                            {employees.data.map((emp) => (
                                <Link
                                    key={emp.id}
                                    href={route('employees.show', emp.id)}
                                    className="block p-4 transition-colors hover:bg-slate-50"
                                >
                                    <div className="flex items-start justify-between gap-2">
                                        <div>
                                            <p className="font-semibold text-slate-900">{emp.full_name}</p>
                                            <p className="font-mono text-[11.5px] text-slate-500">{emp.employee_number}</p>
                                        </div>
                                        <Badge tone={employeeStatusTone(emp.status)}>{emp.status_label}</Badge>
                                    </div>
                                    <p className="mt-2 text-[12.5px] text-slate-700">
                                        {emp.position?.name ?? '—'} · {emp.department?.name ?? '—'}
                                    </p>
                                    <div className="mt-1.5 flex items-center justify-between text-[12px] text-slate-500">
                                        <span>
                                            {emp.active_placement
                                                ? emp.active_placement.site_name ?? emp.active_placement.office_name
                                                : 'Belum ditempatkan'}
                                        </span>
                                        <span className="font-medium text-[#0f766e]">{emp.contract_type}</span>
                                    </div>
                                </Link>
                            ))}
                        </div>
                    </>
                )}

                <Pagination
                    links={employees.links}
                    from={employees.from}
                    to={employees.to}
                    total={employees.total}
                />
            </Card>
        </AppLayout>
    );
}
