import { Link } from '@inertiajs/react';
import {
    AlertTriangle,
    ArrowRight,
    Building2,
    CalendarClock,
    GitBranch,
    MapPin,
    UserX,
    Users,
} from 'lucide-react';
import AppLayout from '@/Layouts/AppLayout';
import { Badge, Card, CardHeader, StatCard } from '@/Components/UI';
import { formatDateId } from '@/lib/format';

interface DistributionRow {
    id: number;
    code: string;
    name: string;
    office_name?: string;
    total: number;
}

interface ExpiringContractRow {
    id: number;
    employee_number: string;
    full_name: string;
    position_name: string | null;
    contract_type: string;
    contract_end_date: string;
    days_remaining: number;
    office_name: string | null;
    region_name: string | null;
    site_name: string | null;
}

interface UnplacedRow {
    id: number;
    employee_number: string;
    full_name: string;
    department_name: string | null;
    position_name: string | null;
    join_date: string;
}

export default function DashboardIndex({
    isGlobal,
    stats,
    employeesByOffice,
    employeesByRegion,
    expiringContracts,
    unplacedEmployees,
}: {
    isGlobal: boolean;
    stats: {
        active_employees: number;
        active_sites: number;
        active_offices: number;
        active_regions: number;
        expiring_contracts: number;
        unplaced_employees: number;
    };
    employeesByOffice: DistributionRow[];
    employeesByRegion: DistributionRow[];
    expiringContracts: ExpiringContractRow[];
    unplacedEmployees: UnplacedRow[];
}) {
    const maxOffice = Math.max(1, ...employeesByOffice.map((r) => Number(r.total)));
    const maxRegion = Math.max(1, ...employeesByRegion.map((r) => Number(r.total)));

    return (
        <AppLayout
            title="Dashboard"
            subtitle={
                isGlobal
                    ? 'Ringkasan organisasi dan karyawan aktif di seluruh kantor & wilayah.'
                    : 'Ringkasan karyawan dan site dalam cakupan wilayah/site tanggung jawab Anda.'
            }
        >
            {/* Stat Cards */}
            <div className="grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-4">
                <StatCard
                    label="Karyawan Aktif"
                    value={stats.active_employees}
                    hint={isGlobal ? 'Seluruh kantor & site' : 'Di cakupan Anda'}
                    icon={Users}
                    tone="accent"
                    href={route('employees.index', { status: 'aktif' })}
                />
                <StatCard
                    label="Site Aktif"
                    value={stats.active_sites}
                    hint={`${stats.active_offices} kantor · ${stats.active_regions} wilayah`}
                    icon={MapPin}
                    tone="default"
                    href={route('sites.index')}
                />
                <StatCard
                    label="Kontrak < 30 Hari"
                    value={stats.expiring_contracts}
                    hint="Perlu evaluasi perpanjangan"
                    icon={CalendarClock}
                    tone={stats.expiring_contracts > 0 ? 'warning' : 'default'}
                />
                {isGlobal ? (
                    <StatCard
                        label="Belum Ditempatkan"
                        value={stats.unplaced_employees}
                        hint="Karyawan aktif tanpa site/kantor"
                        icon={UserX}
                        tone={stats.unplaced_employees > 0 ? 'danger' : 'default'}
                        href={route('employees.index', { unplaced: 1 })}
                    />
                ) : (
                    <StatCard
                        label="Wilayah Cakupan"
                        value={stats.active_regions}
                        hint="Akses terbatas sesuai penugasan"
                        icon={GitBranch}
                        tone="default"
                        href={route('regions.index')}
                    />
                )}
            </div>

            {/* Distribution Section */}
            <div className="mt-6 grid grid-cols-1 gap-6 lg:grid-cols-2">
                <Card>
                    <CardHeader
                        title="Karyawan Aktif per Kantor"
                        description="Berdasarkan penempatan aktif saat ini."
                        action={<Building2 className="h-4 w-4 text-slate-400" />}
                    />
                    <div className="space-y-4 p-5">
                        {employeesByOffice.length === 0 ? (
                            <p className="text-[13px] text-slate-500">Belum ada data penempatan aktif.</p>
                        ) : (
                            employeesByOffice.map((row) => {
                                const pct = Math.round((Number(row.total) / maxOffice) * 100);
                                return (
                                    <div key={row.id} className="space-y-1.5">
                                        <div className="flex items-center justify-between gap-2 text-[13px]">
                                            <Link
                                                href={route('employees.index', { office_id: row.id, status: 'aktif' })}
                                                className="truncate font-medium text-slate-800 hover:text-[#0f766e]"
                                            >
                                                {row.name}
                                            </Link>
                                            <span className="shrink-0 font-semibold text-slate-900 tabular-nums">
                                                {row.total}
                                            </span>
                                        </div>
                                        <div className="h-2.5 w-full overflow-hidden rounded-full bg-slate-100">
                                            <div
                                                className="h-full rounded-full bg-[#0f2d3e] transition-all"
                                                style={{ width: `${pct}%` }}
                                            />
                                        </div>
                                    </div>
                                );
                            })
                        )}
                    </div>
                </Card>

                <Card>
                    <CardHeader
                        title="Karyawan Aktif per Wilayah"
                        description="Sebaran tenaga kerja di seluruh wilayah operasional."
                        action={<GitBranch className="h-4 w-4 text-slate-400" />}
                    />
                    <div className="space-y-4 p-5">
                        {employeesByRegion.length === 0 ? (
                            <p className="text-[13px] text-slate-500">Belum ada data penempatan wilayah.</p>
                        ) : (
                            employeesByRegion.map((row) => {
                                const pct = Math.round((Number(row.total) / maxRegion) * 100);
                                return (
                                    <div key={row.id} className="space-y-1.5">
                                        <div className="flex items-center justify-between gap-2 text-[13px]">
                                            <div className="min-w-0">
                                                <Link
                                                    href={route('employees.index', { region_id: row.id, status: 'aktif' })}
                                                    className="truncate font-medium text-slate-800 hover:text-[#0f766e]"
                                                >
                                                    {row.name}
                                                </Link>
                                                {row.office_name && (
                                                    <span className="ml-2 text-[11.5px] text-slate-400">
                                                        {row.office_name}
                                                    </span>
                                                )}
                                            </div>
                                            <span className="shrink-0 font-semibold text-slate-900 tabular-nums">
                                                {row.total}
                                            </span>
                                        </div>
                                        <div className="h-2.5 w-full overflow-hidden rounded-full bg-slate-100">
                                            <div
                                                className="h-full rounded-full bg-[#0d9488] transition-all"
                                                style={{ width: `${pct}%` }}
                                            />
                                        </div>
                                    </div>
                                );
                            })
                        )}
                    </div>
                </Card>
            </div>

            {/* Alerts Section */}
            <div className="mt-6 grid grid-cols-1 gap-6 xl:grid-cols-3">
                {/* Expiring contracts */}
                <Card className={isGlobal ? 'xl:col-span-2' : 'xl:col-span-3'}>
                    <CardHeader
                        title="Kontrak Berakhir dalam 30 Hari"
                        description="Daftar karyawan PKWT yang masa kontraknya segera berakhir."
                        action={
                            <Badge tone={expiringContracts.length > 0 ? 'warning' : 'success'}>
                                {expiringContracts.length} karyawan
                            </Badge>
                        }
                    />
                    {expiringContracts.length === 0 ? (
                        <div className="px-5 py-8 text-center text-[13.5px] text-slate-500">
                            Tidak ada kontrak yang akan berakhir dalam 30 hari ke depan.
                        </div>
                    ) : (
                        <div className="overflow-x-auto">
                            <table className="min-w-full divide-y divide-slate-100 text-[13px]">
                                <thead className="bg-slate-50/70 text-left text-[11.5px] font-semibold tracking-wider text-slate-500 uppercase">
                                    <tr>
                                        <th className="px-5 py-3">Karyawan</th>
                                        <th className="px-5 py-3">Penempatan</th>
                                        <th className="px-5 py-3">Berakhir</th>
                                        <th className="px-5 py-3 text-right">Sisa</th>
                                    </tr>
                                </thead>
                                <tbody className="divide-y divide-slate-100 bg-white">
                                    {expiringContracts.map((emp) => (
                                        <tr key={emp.id} className="hover:bg-slate-50/70">
                                            <td className="px-5 py-3.5">
                                                <Link
                                                    href={route('employees.show', emp.id)}
                                                    className="font-semibold text-slate-900 hover:text-[#0f766e]"
                                                >
                                                    {emp.full_name}
                                                </Link>
                                                <p className="text-[12px] text-slate-500">
                                                    <span className="font-mono">{emp.employee_number}</span>
                                                    {emp.position_name ? ` · ${emp.position_name}` : ''}
                                                </p>
                                            </td>
                                            <td className="px-5 py-3.5 text-slate-600">
                                                <p>{emp.site_name ?? emp.office_name ?? '—'}</p>
                                                <p className="text-[11.5px] text-slate-400">{emp.region_name ?? ''}</p>
                                            </td>
                                            <td className="px-5 py-3.5 whitespace-nowrap text-slate-700 tabular-nums">
                                                {formatDateId(emp.contract_end_date)}
                                            </td>
                                            <td className="px-5 py-3.5 text-right whitespace-nowrap">
                                                <Badge tone={emp.days_remaining <= 14 ? 'danger' : 'warning'}>
                                                    {emp.days_remaining} hari
                                                </Badge>
                                            </td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                    )}
                </Card>

                {/* Unplaced Employees (global roles only) */}
                {isGlobal && (
                    <Card>
                        <CardHeader
                            title="Tanpa Penempatan Aktif"
                            description="Karyawan aktif yang belum memiliki penempatan."
                            action={
                                unplacedEmployees.length > 0 ? (
                                    <AlertTriangle className="h-4 w-4 text-rose-500" />
                                ) : undefined
                            }
                        />
                        {unplacedEmployees.length === 0 ? (
                            <div className="px-5 py-8 text-center text-[13.5px] text-slate-500">
                                Semua karyawan aktif sudah memiliki penempatan.
                            </div>
                        ) : (
                            <ul className="divide-y divide-slate-100">
                                {unplacedEmployees.map((emp) => (
                                    <li key={emp.id} className="px-5 py-3.5 hover:bg-slate-50/70">
                                        <Link
                                            href={route('employees.show', emp.id)}
                                            className="flex items-center justify-between gap-3"
                                        >
                                            <div className="min-w-0">
                                                <p className="truncate text-[13.5px] font-semibold text-slate-900">
                                                    {emp.full_name}
                                                </p>
                                                <p className="truncate text-[12px] text-slate-500">
                                                    <span className="font-mono">{emp.employee_number}</span>
                                                    {emp.position_name ? ` · ${emp.position_name}` : ''}
                                                </p>
                                            </div>
                                            <ArrowRight className="h-4 w-4 shrink-0 text-slate-400" />
                                        </Link>
                                    </li>
                                ))}
                            </ul>
                        )}
                    </Card>
                )}
            </div>
        </AppLayout>
    );
}
