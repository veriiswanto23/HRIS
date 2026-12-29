import { useState, type FormEvent } from 'react';
import { router, useForm } from '@inertiajs/react';
import {
    Banknote,
    Building2,
    History,
    KeyRound,
    Lock,
    MapPin,
    Pencil,
    Plus,
    Search,
    ShieldCheck,
    UserCog,
    Users,
} from 'lucide-react';
import AppLayout from '@/Layouts/AppLayout';
import { MultiSelectComboBox, type ComboOption } from '@/Components/ComboBox';
import { CompanyTab, type CompanySettingForm } from './CompanyTab';
import {
    Badge,
    Button,
    Card,
    CardHeader,
    EmptyState,
    Field,
    Modal,
    Pagination,
    inputClass,
} from '@/Components/UI';
import { formatDateId, formatRupiah, roleBadgeTone } from '@/lib/format';
import type { Paginated, SelectOption } from '@/types';
import { confirmAction } from '@/lib/swal';

interface SalaryRecord {
    id: number;
    base_salary_idr: number;
    tunj_jab_idr: number;
    meal_allowance_per_day_idr: number;
    transport_allowance_per_day_idr: number;
    effective_date: string | null;
    end_date?: string | null;
    is_active?: boolean;
    notes?: string | null;
}

interface TaxBpjsProfile {
    ptkp_status: string;
    bpjs_kes_active: boolean;
    bpjs_tk_active: boolean;
    bpjs_jp_active: boolean;
    bpjs_jkk_rate_percent: string;
    effective_date: string | null;
}

interface EmployeeSalaryRow {
    id: number;
    employee_number: string;
    full_name: string;
    department_name: string | null;
    position_name: string | null;
    region_id: number | null;
    region_name: string;
    site_id: number | null;
    site_name: string;
    active_salary: SalaryRecord | null;
    salary_history: SalaryRecord[];
    tax_bpjs: TaxBpjsProfile | null;
}

interface RegionOption {
    id: number;
    code: string;
    name: string;
    is_active: boolean;
    active_employees_count: number;
}

interface SiteOption {
    id: number;
    region_id: number;
    region_name: string | null;
    code: string;
    name: string;
    is_active: boolean;
    active_employees_count: number;
}

interface RegionalAllowanceRow {
    id: number;
    region_id: number;
    region_code: string | null;
    region_name: string | null;
    site_id: number | null;
    site_name: string | null;
    amount_idr: number;
    effective_date: string | null;
    is_active: boolean;
    notes: string | null;
}

interface ManagedUser {
    id: number;
    name: string;
    email: string;
    role: string;
    role_label: string;
    use_custom_permissions: boolean;
    custom_modules: string[];
    effective_modules_count: number;
    is_active: boolean;
    must_change_password: boolean;
    last_login_at: string | null;
    employee: { id: number; employee_number: string; full_name: string } | null;
    region_ids: number[];
    site_ids: number[];
    scope_labels: string[];
}

export default function SettingsIndex({
    activeTab,
    canManageUsers,
    canManageCompany,
    companySetting,
    filters,
    employees,
    regions,
    sites,
    regionalAllowances,
    ptkpStatuses,
    users,
    roleOptions,
    moduleOptions,
    rolePermissions,
    employeeOptions,
}: {
    activeTab: 'gaji' | 'wilayah' | 'perusahaan' | 'role' | 'permission';
    canManageUsers: boolean;
    canManageCompany: boolean;
    companySetting: CompanySettingForm;
    filters: { search: string; region_id: string; role: string };
    employees: EmployeeSalaryRow[];
    regions: RegionOption[];
    sites: SiteOption[];
    regionalAllowances: RegionalAllowanceRow[];
    ptkpStatuses: string[];
    users: Paginated<ManagedUser> | null;
    roleOptions: SelectOption[];
    moduleOptions: ComboOption[];
    rolePermissions: Record<string, string[]>;
    employeeOptions: Array<{ id: number; employee_number: string; full_name: string }>;
}) {
    const [search, setSearch] = useState(filters.search);
    const [regionFilter, setRegionFilter] = useState(filters.region_id);
    const [roleFilter, setRoleFilter] = useState(filters.role);

    // Modals Tab Gaji
    const [salaryTarget, setSalaryTarget] = useState<EmployeeSalaryRow | null>(null);
    const [historyTarget, setHistoryTarget] = useState<EmployeeSalaryRow | null>(null);
    const [taxTarget, setTaxTarget] = useState<EmployeeSalaryRow | null>(null);

    // Modals Tab Wilayah
    const [allowanceModal, setAllowanceModal] = useState(false);

    // Modals Tab Role
    const [userModalOpen, setUserModalOpen] = useState(false);
    const [editingUser, setEditingUser] = useState<ManagedUser | null>(null);

    const todayStr = new Date().toISOString().slice(0, 10);

    const salaryForm = useForm({
        base_salary_idr: '0',
        tunj_jab_idr: '0',
        meal_allowance_per_day_idr: '35000',
        transport_allowance_per_day_idr: '25000',
        effective_date: todayStr,
        notes: '',
    });

    const taxForm = useForm({
        ptkp_status: 'TK/0',
        bpjs_kes_active: true,
        bpjs_tk_active: true,
        bpjs_jp_active: true,
        bpjs_jkk_rate_percent: '0.24',
        effective_date: todayStr,
    });

    const allowanceForm = useForm({
        region_id: regions[0]?.id ? String(regions[0].id) : '',
        site_id: '',
        amount_idr: '500000',
        effective_date: todayStr,
        is_active: true,
        notes: '',
    });

    const bulkSalaryForm = useForm({
        region_id: regions[0]?.id ? String(regions[0].id) : '',
        site_id: '',
        base_salary_idr: '5500000',
        update_allowances: false,
        tunj_jab_idr: '0',
        meal_allowance_per_day_idr: '35000',
        transport_allowance_per_day_idr: '25000',
        effective_date: todayStr,
        notes: '',
    });

    const userForm = useForm({
        name: '',
        email: '',
        password: '',
        role: 'teknisi_cam_gps',
        employee_id: '',
        is_active: true,
        must_change_password: true,
        region_ids: [] as number[],
        site_ids: [] as number[],
        use_custom_permissions: false,
        custom_modules: [] as string[],
    });

    const initialPermRole = 'control_room';
    const permForm = useForm({
        role: initialPermRole,
        modules: rolePermissions[initialPermRole] ?? ([] as string[]),
    });

    const handlePermRoleChange = (nextRole: string) => {
        permForm.setData({
            role: nextRole,
            modules: rolePermissions[nextRole] ?? [],
        });
    };

    const switchTab = (nextTab: 'gaji' | 'wilayah' | 'perusahaan' | 'role' | 'permission') => {
        router.get(route('settings.index'), { tab: nextTab }, { preserveState: false });
    };

    const applyFilter = (e: FormEvent) => {
        e.preventDefault();
        router.get(
            route('settings.index'),
            {
                tab: activeTab,
                search: search || undefined,
                region_id: activeTab === 'gaji' ? regionFilter || undefined : undefined,
                role: activeTab === 'role' ? roleFilter || undefined : undefined,
            },
            { preserveState: true, replace: true },
        );
    };

    const openSalaryModal = (emp: EmployeeSalaryRow) => {
        salaryForm.clearErrors();
        salaryForm.setData({
            base_salary_idr: String(emp.active_salary?.base_salary_idr ?? 0),
            tunj_jab_idr: String(emp.active_salary?.tunj_jab_idr ?? 0),
            meal_allowance_per_day_idr: String(emp.active_salary?.meal_allowance_per_day_idr ?? 0),
            transport_allowance_per_day_idr: String(emp.active_salary?.transport_allowance_per_day_idr ?? 0),
            effective_date: todayStr,
            notes: '',
        });
        setSalaryTarget(emp);
    };

    const openTaxModal = (emp: EmployeeSalaryRow) => {
        taxForm.clearErrors();
        taxForm.setData({
            ptkp_status: emp.tax_bpjs?.ptkp_status ?? 'TK/0',
            bpjs_kes_active: emp.tax_bpjs?.bpjs_kes_active ?? false,
            bpjs_tk_active: emp.tax_bpjs?.bpjs_tk_active ?? false,
            bpjs_jp_active: emp.tax_bpjs?.bpjs_jp_active ?? true,
            bpjs_jkk_rate_percent: emp.tax_bpjs?.bpjs_jkk_rate_percent ?? '0.24',
            effective_date: todayStr,
        });
        setTaxTarget(emp);
    };

    const openCreateAllowance = (preset?: RegionalAllowanceRow) => {
        allowanceForm.clearErrors();
        allowanceForm.setData({
            region_id: preset ? String(preset.region_id) : regions[0]?.id ? String(regions[0].id) : '',
            site_id: preset?.site_id ? String(preset.site_id) : '',
            amount_idr: preset ? String(preset.amount_idr) : '500000',
            effective_date: todayStr,
            is_active: preset ? preset.is_active : true,
            notes: preset?.notes ?? '',
        });
        setAllowanceModal(true);
    };

    const openCreateUser = () => {
        userForm.clearErrors();
        setEditingUser(null);
        userForm.reset();
        setUserModalOpen(true);
    };

    const openEditUser = (u: ManagedUser) => {
        userForm.clearErrors();
        setEditingUser(u);
        userForm.setData({
            name: u.name,
            email: u.email,
            password: '',
            role: u.role,
            employee_id: u.employee ? String(u.employee.id) : '',
            is_active: u.is_active,
            must_change_password: u.must_change_password,
            region_ids: u.region_ids,
            site_ids: u.site_ids,
            use_custom_permissions: u.use_custom_permissions,
            custom_modules: u.use_custom_permissions
                ? u.custom_modules
                : (rolePermissions[u.role] ?? []),
        });
        setUserModalOpen(true);
    };

    const toggleScopeId = (key: 'region_ids' | 'site_ids', id: number) => {
        const cur = userForm.data[key];
        userForm.setData(key, cur.includes(id) ? cur.filter((x) => x !== id) : [...cur, id]);
    };

    const allowanceSites = sites.filter((s) => String(s.region_id) === allowanceForm.data.region_id);
    const bulkSites = sites.filter((s) => String(s.region_id) === bulkSalaryForm.data.region_id);
    const selectedBulkRegion = regions.find((r) => String(r.id) === bulkSalaryForm.data.region_id);
    const selectedBulkSite = bulkSites.find((s) => String(s.id) === bulkSalaryForm.data.site_id);
    const bulkAffectedCount = selectedBulkSite
        ? selectedBulkSite.active_employees_count
        : (selectedBulkRegion?.active_employees_count ?? 0);

    const tabs = [
        { id: 'gaji' as const, label: 'Gaji & BPJS Karyawan', icon: Banknote },
        { id: 'wilayah' as const, label: 'Gaji & Tunjangan Wilayah', icon: MapPin },
        ...(canManageCompany
            ? [{ id: 'perusahaan' as const, label: 'Perusahaan & Logo', icon: Building2 }]
            : []),
        ...(canManageUsers
            ? [
                  { id: 'role' as const, label: 'Pengguna & Role', icon: UserCog },
                  { id: 'permission' as const, label: 'Permission Modul', icon: KeyRound },
              ]
            : []),
    ];

    return (
        <AppLayout
            title="Pengaturan"
            subtitle="Konfigurasi gaji, tunjangan wilayah, profil & logo perusahaan, role, dan permission."
            actions={
                activeTab === 'role' && canManageUsers ? (
                    <Button size="sm" onClick={openCreateUser}>
                        <Plus className="h-4 w-4" />
                        <span>Tambah Pengguna</span>
                    </Button>
                ) : activeTab === 'wilayah' ? (
                    <Button size="sm" onClick={() => openCreateAllowance()}>
                        <Plus className="h-4 w-4" />
                        <span>Tunjangan Wilayah</span>
                    </Button>
                ) : undefined
            }
        >
            {/* Tab Navigation */}
            <div className="mb-5 flex flex-wrap gap-2 border-b border-slate-200 pb-3">
                {tabs.map((t) => {
                    const Icon = t.icon;
                    const active = activeTab === t.id;
                    return (
                        <button
                            key={t.id}
                            type="button"
                            onClick={() => switchTab(t.id)}
                            className={`inline-flex items-center gap-2 rounded-lg px-3.5 py-2 text-[13px] font-medium transition-colors ${
                                active
                                    ? 'bg-[#0f2d3e] text-white'
                                    : 'bg-white text-slate-600 ring-1 ring-slate-200 hover:bg-slate-50'
                            }`}
                        >
                            <Icon className="h-4 w-4" />
                            <span>{t.label}</span>
                        </button>
                    );
                })}
            </div>

            {/* TAB: Perusahaan, Logo & Kop Surat */}
            {activeTab === 'perusahaan' && canManageCompany && (
                <CompanyTab initial={companySetting} />
            )}

            {/* TAB 1: Gaji & BPJS per Karyawan */}
            {activeTab === 'gaji' && (
                <Card>
                    <CardHeader
                        title="Pengaturan Gaji Pokok, Tunjangan & BPJS per Karyawan"
                        description="Setiap perubahan menyimpan riwayat baru (append-only) tanpa menimpa data gaji sebelumnya."
                    />
                    <div className="border-b border-slate-100 p-4">
                        <form onSubmit={applyFilter} className="flex flex-col gap-2 sm:flex-row">
                            <div className="relative flex-1 sm:max-w-sm">
                                <Search className="absolute top-1/2 left-3 h-4 w-4 -translate-y-1/2 text-slate-400" />
                                <input
                                    type="text"
                                    value={search}
                                    onChange={(e) => setSearch(e.target.value)}
                                    placeholder="Cari nama atau nomor induk..."
                                    className={`${inputClass} pl-9`}
                                />
                            </div>
                            <select
                                value={regionFilter}
                                onChange={(e) => setRegionFilter(e.target.value)}
                                className={`${inputClass} sm:w-56`}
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

                    {employees.length === 0 ? (
                        <EmptyState
                            icon={Users}
                            title="Tidak ada karyawan aktif ditemukan"
                            description="Ubah filter pencarian atau wilayah untuk melihat daftar karyawan."
                        />
                    ) : (
                        <div className="overflow-x-auto">
                            <table className="w-full min-w-[960px] text-left text-[13px]">
                                <thead className="border-b border-slate-100 bg-slate-50/70 text-[11px] font-semibold tracking-wide text-slate-500 uppercase">
                                    <tr>
                                        <th className="px-4 py-3">Karyawan / Penempatan</th>
                                        <th className="px-3 py-3 text-right">Gaji Pokok</th>
                                        <th className="px-3 py-3 text-right">Tunj. Jabatan</th>
                                        <th className="px-3 py-3 text-right">Makan / Trans</th>
                                        <th className="px-3 py-3">PTKP &amp; BPJS</th>
                                        <th className="px-3 py-3">Berlaku Mulai</th>
                                        <th className="px-4 py-3 text-right">Aksi</th>
                                    </tr>
                                </thead>
                                <tbody className="divide-y divide-slate-100">
                                    {employees.map((emp) => (
                                        <tr key={emp.id} className="align-top hover:bg-slate-50/60">
                                            <td className="px-4 py-3">
                                                <p className="font-semibold text-slate-900">{emp.full_name}</p>
                                                <p className="font-mono text-[11px] text-slate-500">
                                                    {emp.employee_number} · {emp.position_name || '—'}
                                                </p>
                                                <p className="text-[11.5px] text-slate-500">
                                                    {emp.region_name} · {emp.site_name}
                                                </p>
                                            </td>
                                            <td className="px-3 py-3 text-right font-semibold whitespace-nowrap tabular-nums text-slate-900">
                                                {emp.active_salary
                                                    ? formatRupiah(emp.active_salary.base_salary_idr)
                                                    : 'Belum diatur'}
                                            </td>
                                            <td className="px-3 py-3 text-right whitespace-nowrap tabular-nums text-slate-700">
                                                {formatRupiah(emp.active_salary?.tunj_jab_idr ?? 0)}
                                            </td>
                                            <td className="px-3 py-3 text-right whitespace-nowrap tabular-nums text-[12px] text-slate-600">
                                                <div>{formatRupiah(emp.active_salary?.meal_allowance_per_day_idr ?? 0)}/hr</div>
                                                <div className="text-slate-400">
                                                    {formatRupiah(emp.active_salary?.transport_allowance_per_day_idr ?? 0)}/hr
                                                </div>
                                            </td>
                                            <td className="px-3 py-3">
                                                <div className="flex flex-wrap gap-1">
                                                    <Badge tone="info">{emp.tax_bpjs?.ptkp_status ?? 'TK/0'}</Badge>
                                                    <Badge tone={emp.tax_bpjs?.bpjs_kes_active ? 'success' : 'danger'}>
                                                        Kes
                                                    </Badge>
                                                    <Badge tone={emp.tax_bpjs?.bpjs_tk_active ? 'success' : 'danger'}>
                                                        TK
                                                    </Badge>
                                                </div>
                                            </td>
                                            <td className="px-3 py-3 whitespace-nowrap text-[12px] text-slate-600">
                                                {formatDateId(emp.active_salary?.effective_date)}
                                            </td>
                                            <td className="px-4 py-3 text-right">
                                                <div className="inline-flex flex-wrap justify-end gap-1.5">
                                                    <Button
                                                        size="sm"
                                                        variant="secondary"
                                                        onClick={() => openSalaryModal(emp)}
                                                    >
                                                        <Pencil className="h-3.5 w-3.5" />
                                                        Gaji
                                                    </Button>
                                                    <Button
                                                        size="sm"
                                                        variant="secondary"
                                                        onClick={() => openTaxModal(emp)}
                                                    >
                                                        <ShieldCheck className="h-3.5 w-3.5" />
                                                        BPJS
                                                    </Button>
                                                    {emp.salary_history.length > 0 && (
                                                        <Button
                                                            size="sm"
                                                            variant="ghost"
                                                            title="Riwayat gaji"
                                                            onClick={() => setHistoryTarget(emp)}
                                                        >
                                                            <History className="h-3.5 w-3.5" />
                                                        </Button>
                                                    )}
                                                </div>
                                            </td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                    )}
                </Card>
            )}

            {/* TAB 2: Gaji Pokok Massal & Tunjangan Daerah per Wilayah */}
            {activeTab === 'wilayah' && (
                <div className="grid grid-cols-1 gap-5 xl:grid-cols-3">
                    {/* Daftar Tunjangan Daerah per Wilayah / Site */}
                    <Card className="xl:col-span-2">
                        <CardHeader
                            title="Tunjangan Daerah per Wilayah / Site"
                            description="Otomatis ditambahkan & diprorata sesuai hari kerja aktif karyawan di site/wilayah tersebut. Tarif khusus site mengalahkan tarif wilayah."
                            action={
                                <Button size="sm" variant="secondary" onClick={() => openCreateAllowance()}>
                                    <Plus className="h-4 w-4" />
                                    Tambah
                                </Button>
                            }
                        />
                        {regionalAllowances.length === 0 ? (
                            <EmptyState
                                icon={MapPin}
                                title="Belum ada tunjangan daerah"
                                description="Tambahkan nominal tunjangan daerah berdasarkan wilayah atau site."
                            />
                        ) : (
                            <div className="overflow-x-auto">
                                <table className="w-full min-w-[600px] text-left text-[13px]">
                                    <thead className="border-b border-slate-100 bg-slate-50/70 text-[11px] font-semibold tracking-wide text-slate-500 uppercase">
                                        <tr>
                                            <th className="px-5 py-3">Wilayah / Site</th>
                                            <th className="px-3 py-3 text-right">Nominal / Bulan</th>
                                            <th className="px-3 py-3">Berlaku Mulai</th>
                                            <th className="px-3 py-3">Status</th>
                                            <th className="px-5 py-3 text-right">Aksi</th>
                                        </tr>
                                    </thead>
                                    <tbody className="divide-y divide-slate-100">
                                        {regionalAllowances.map((ra) => (
                                            <tr key={ra.id} className="hover:bg-slate-50/60">
                                                <td className="px-5 py-3">
                                                    <p className="font-semibold text-slate-900">
                                                        {ra.region_name}
                                                    </p>
                                                    <p className="text-[11.5px] text-slate-500">
                                                        {ra.site_name
                                                            ? `Khusus Site: ${ra.site_name}`
                                                            : 'Berlaku semua site di wilayah ini'}
                                                    </p>
                                                    {ra.notes && (
                                                        <p className="text-[11px] text-slate-400">{ra.notes}</p>
                                                    )}
                                                </td>
                                                <td className="px-3 py-3 text-right font-semibold whitespace-nowrap tabular-nums text-[#0f2d3e]">
                                                    {formatRupiah(ra.amount_idr)}
                                                </td>
                                                <td className="px-3 py-3 whitespace-nowrap text-[12.5px] text-slate-600">
                                                    {formatDateId(ra.effective_date)}
                                                </td>
                                                <td className="px-3 py-3">
                                                    <Badge tone={ra.is_active ? 'success' : 'neutral'}>
                                                        {ra.is_active ? 'Aktif' : 'Nonaktif'}
                                                    </Badge>
                                                </td>
                                                <td className="px-5 py-3 text-right">
                                                    <div className="inline-flex gap-1.5">
                                                        <Button
                                                            size="sm"
                                                            variant="secondary"
                                                            onClick={() => openCreateAllowance(ra)}
                                                        >
                                                            Ubah
                                                        </Button>
                                                        <Button
                                                            size="sm"
                                                            variant="ghost"
                                                            onClick={() =>
                                                                router.patch(
                                                                    route('settings.regional-allowances.toggle', ra.id),
                                                                )
                                                            }
                                                        >
                                                            {ra.is_active ? 'Nonaktifkan' : 'Aktifkan'}
                                                        </Button>
                                                    </div>
                                                </td>
                                            </tr>
                                        ))}
                                    </tbody>
                                </table>
                            </div>
                        )}
                    </Card>

                    {/* Form Terapkan Gaji Pokok Massal per Wilayah */}
                    <Card>
                        <CardHeader
                            title="Set Gaji Pokok per Wilayah (Massal)"
                            description="Membuat riwayat gaji baru untuk seluruh karyawan aktif di wilayah/site terpilih tanpa menimpa riwayat lama."
                        />
                        <form
                            onSubmit={async (e) => {
                                e.preventDefault();
                                if (bulkAffectedCount === 0) {
                                    bulkSalaryForm.post(route('settings.bulk-salary.store'));
                                    return;
                                }
                                const ok = await confirmAction({
                                    title: 'Terapkan Gaji Pokok Massal?',
                                    text: `Gaji pokok ${formatRupiah(bulkSalaryForm.data.base_salary_idr)} akan diterapkan ke ${bulkAffectedCount} karyawan aktif di ${selectedBulkSite ? selectedBulkSite.name : selectedBulkRegion?.name}. Riwayat gaji lama tetap tersimpan.`,
                                    confirmText: 'Ya, Terapkan',
                                    icon: 'warning',
                                    tone: 'warning',
                                });
                                if (!ok) return;
                                bulkSalaryForm.post(route('settings.bulk-salary.store'));
                            }}
                            className="space-y-3.5 p-5"
                        >
                            <Field label="Wilayah" error={bulkSalaryForm.errors.region_id} required>
                                <select
                                    className={inputClass}
                                    value={bulkSalaryForm.data.region_id}
                                    onChange={(e) =>
                                        bulkSalaryForm.setData({
                                            ...bulkSalaryForm.data,
                                            region_id: e.target.value,
                                            site_id: '',
                                        })
                                    }
                                    required
                                >
                                    {regions.map((r) => (
                                        <option key={r.id} value={r.id}>
                                            {r.name} ({r.active_employees_count} karyawan)
                                        </option>
                                    ))}
                                </select>
                            </Field>

                            <Field label="Site (Opsional)" error={bulkSalaryForm.errors.site_id}>
                                <select
                                    className={inputClass}
                                    value={bulkSalaryForm.data.site_id}
                                    onChange={(e) => bulkSalaryForm.setData('site_id', e.target.value)}
                                >
                                    <option value="">Seluruh site di wilayah ini</option>
                                    {bulkSites.map((s) => (
                                        <option key={s.id} value={s.id}>
                                            {s.name} ({s.active_employees_count} karyawan)
                                        </option>
                                    ))}
                                </select>
                            </Field>

                            <Field label="Gaji Pokok Baru (Rp)" error={bulkSalaryForm.errors.base_salary_idr} required>
                                <input
                                    type="number"
                                    min={0}
                                    className={inputClass}
                                    value={bulkSalaryForm.data.base_salary_idr}
                                    onChange={(e) => bulkSalaryForm.setData('base_salary_idr', e.target.value)}
                                    required
                                />
                            </Field>

                            <label className="flex items-start gap-2 text-[12.5px] text-slate-700">
                                <input
                                    type="checkbox"
                                    className="mt-0.5 h-4 w-4 rounded border-slate-300 text-[#0d9488]"
                                    checked={bulkSalaryForm.data.update_allowances}
                                    onChange={(e) =>
                                        bulkSalaryForm.setData('update_allowances', e.target.checked)
                                    }
                                />
                                <span>Ikut ubah Tunjangan Jabatan, Uang Makan &amp; Transport (jika tidak dicentang, nilai lama tiap karyawan dipertahankan)</span>
                            </label>

                            {bulkSalaryForm.data.update_allowances && (
                                <div className="space-y-3 rounded-lg bg-slate-50 p-3">
                                    <Field label="Tunjangan Jabatan (Rp)">
                                        <input
                                            type="number"
                                            min={0}
                                            className={inputClass}
                                            value={bulkSalaryForm.data.tunj_jab_idr}
                                            onChange={(e) => bulkSalaryForm.setData('tunj_jab_idr', e.target.value)}
                                        />
                                    </Field>
                                    <div className="grid grid-cols-2 gap-2">
                                        <Field label="Uang Makan/hr">
                                            <input
                                                type="number"
                                                min={0}
                                                className={inputClass}
                                                value={bulkSalaryForm.data.meal_allowance_per_day_idr}
                                                onChange={(e) =>
                                                    bulkSalaryForm.setData('meal_allowance_per_day_idr', e.target.value)
                                                }
                                            />
                                        </Field>
                                        <Field label="Transport/hr">
                                            <input
                                                type="number"
                                                min={0}
                                                className={inputClass}
                                                value={bulkSalaryForm.data.transport_allowance_per_day_idr}
                                                onChange={(e) =>
                                                    bulkSalaryForm.setData(
                                                        'transport_allowance_per_day_idr',
                                                        e.target.value,
                                                    )
                                                }
                                            />
                                        </Field>
                                    </div>
                                </div>
                            )}

                            <Field label="Berlaku Mulai" error={bulkSalaryForm.errors.effective_date} required>
                                <input
                                    type="date"
                                    className={inputClass}
                                    value={bulkSalaryForm.data.effective_date}
                                    onChange={(e) => bulkSalaryForm.setData('effective_date', e.target.value)}
                                    required
                                />
                            </Field>

                            <Field label="Catatan">
                                <input
                                    type="text"
                                    className={inputClass}
                                    value={bulkSalaryForm.data.notes}
                                    onChange={(e) => bulkSalaryForm.setData('notes', e.target.value)}
                                    placeholder="Mis. Penyesuaian UMK 2027"
                                />
                            </Field>

                            <div className="rounded-lg border border-teal-200 bg-teal-50/70 px-3 py-2 text-[12px] text-teal-900">
                                Akan diterapkan ke <strong>{bulkAffectedCount}</strong> karyawan aktif.
                            </div>

                            <Button type="submit" className="w-full" disabled={bulkSalaryForm.processing}>
                                Terapkan Gaji Pokok Wilayah
                            </Button>
                        </form>
                    </Card>
                </div>
            )}

            {/* TAB 3: Pengguna & Role (Super Admin saja) */}
            {activeTab === 'role' && canManageUsers && users && (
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
                                {roleOptions.map((r) => (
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
                        <>
                            <div className="overflow-x-auto">
                                <table className="min-w-full divide-y divide-slate-100 text-[13px]">
                                    <thead className="bg-slate-50/70 text-left text-[11px] font-semibold tracking-wider text-slate-500 uppercase">
                                        <tr>
                                            <th className="px-4 py-3">Pengguna</th>
                                            <th className="px-3 py-3">Role</th>
                                            <th className="px-3 py-3">Cakupan Akses</th>
                                            <th className="px-3 py-3">Login Terakhir</th>
                                            <th className="px-3 py-3">Status</th>
                                            <th className="px-4 py-3 text-right">Aksi</th>
                                        </tr>
                                    </thead>
                                    <tbody className="divide-y divide-slate-100 bg-white">
                                        {users.data.map((u) => (
                                            <tr key={u.id} className="hover:bg-slate-50/60">
                                                <td className="px-4 py-3">
                                                    <p className="font-semibold text-slate-900">{u.name}</p>
                                                    <p className="text-[12px] text-slate-500">{u.email}</p>
                                                    {u.employee && (
                                                        <p className="font-mono text-[11px] text-slate-400">
                                                            {u.employee.employee_number} · {u.employee.full_name}
                                                        </p>
                                                    )}
                                                </td>
                                                <td className="px-3 py-3 whitespace-nowrap">
                                                    <div className="flex flex-col items-start gap-1">
                                                        <Badge tone={roleBadgeTone(u.role)}>{u.role_label}</Badge>
                                                        {u.use_custom_permissions && (
                                                            <Badge tone="info">
                                                                Khusus ({u.effective_modules_count} modul)
                                                            </Badge>
                                                        )}
                                                    </div>
                                                </td>
                                                <td className="px-3 py-3 text-slate-600">
                                                    {u.role === 'control_room' || u.role === 'command_center' ? (
                                                        u.scope_labels.length > 0 ? (
                                                            <div className="flex flex-wrap gap-1">
                                                                {u.scope_labels.map((label, i) => (
                                                                    <Badge key={i} tone="warning" className="whitespace-normal">
                                                                        {label}
                                                                    </Badge>
                                                                ))}
                                                            </div>
                                                        ) : (
                                                            <span className="text-[12px] text-rose-600">Belum diatur</span>
                                                        )
                                                    ) : u.role === 'teknisi_cam_gps' ? (
                                                        <span className="text-[12px] text-slate-500">Data sendiri</span>
                                                    ) : (
                                                        <span className="text-[12px] text-slate-500">Semua wilayah</span>
                                                    )}
                                                </td>
                                                <td className="px-3 py-3 text-[12px] whitespace-nowrap text-slate-500">
                                                    {u.last_login_at || '—'}
                                                </td>
                                                <td className="px-3 py-3">
                                                    <Badge tone={u.is_active ? 'success' : 'neutral'}>
                                                        {u.is_active ? 'Aktif' : 'Nonaktif'}
                                                    </Badge>
                                                </td>
                                                <td className="px-4 py-3 text-right whitespace-nowrap">
                                                    <Button
                                                        size="sm"
                                                        variant="secondary"
                                                        onClick={() => openEditUser(u)}
                                                    >
                                                        <Pencil className="h-3.5 w-3.5" />
                                                        Ubah
                                                    </Button>
                                                </td>
                                            </tr>
                                        ))}
                                    </tbody>
                                </table>
                            </div>
                            <Pagination
                                links={users.links}
                                from={users.from}
                                to={users.to}
                                total={users.total}
                            />
                        </>
                    )}
                </Card>
            )}

            {/* TAB 4: Permission Modul per Role (Super Admin saja) */}
            {activeTab === 'permission' && canManageUsers && (
                <div className="grid grid-cols-1 gap-5 xl:grid-cols-3">
                    <Card className="xl:col-span-2">
                        <CardHeader
                            title="Atur Permission Modul per Role"
                            description="Pilih role lewat combo box, lalu pilih modul-modul yang boleh diakses. Perubahan langsung berlaku pada menu sidebar dan proteksi server (403)."
                        />
                        <form
                            onSubmit={(e) => {
                                e.preventDefault();
                                permForm.post(route('settings.permissions.role.update'), {
                                    preserveScroll: true,
                                });
                            }}
                            className="space-y-5 p-5"
                        >
                            <Field
                                label="Pilih Role"
                                error={permForm.errors.role}
                                hint={
                                    permForm.data.role === 'super_admin'
                                        ? 'Super Admin selalu memiliki seluruh akses modul agar akun tidak terkunci.'
                                        : 'Perubahan berlaku untuk seluruh pengguna dengan role ini (kecuali pengguna dengan permission khusus).'
                                }
                                required
                            >
                                <select
                                    className={inputClass}
                                    value={permForm.data.role}
                                    onChange={(e) => handlePermRoleChange(e.target.value)}
                                >
                                    {roleOptions.map((r) => (
                                        <option key={r.value} value={r.value}>
                                            {r.label} ({(rolePermissions[r.value] ?? []).length} modul aktif)
                                        </option>
                                    ))}
                                </select>
                            </Field>

                            <Field
                                label="Modul yang Diizinkan (Multi-Select Combo Box)"
                                error={permForm.errors.modules}
                            >
                                <MultiSelectComboBox
                                    options={moduleOptions}
                                    value={
                                        permForm.data.role === 'super_admin'
                                            ? moduleOptions.map((m) => m.value)
                                            : permForm.data.modules
                                    }
                                    onChange={(next) => permForm.setData('modules', next)}
                                    disabled={permForm.data.role === 'super_admin'}
                                    placeholder="Klik untuk memilih modul yang boleh diakses..."
                                />
                            </Field>

                            {/* Pratinjau cepat modul terpilih */}
                            <div className="rounded-xl border border-slate-200 bg-slate-50/70 p-4">
                                <p className="mb-2 text-[12px] font-semibold text-slate-700">
                                    Pratinjau Modul Aktif (
                                    {permForm.data.role === 'super_admin'
                                        ? moduleOptions.length
                                        : permForm.data.modules.length}{' '}
                                    / {moduleOptions.length})
                                </p>
                                <div className="flex flex-wrap gap-1.5">
                                    {moduleOptions
                                        .filter((m) =>
                                            permForm.data.role === 'super_admin'
                                                ? true
                                                : permForm.data.modules.includes(m.value),
                                        )
                                        .map((m) => (
                                            <Badge key={m.value} tone="success">
                                                {m.label}
                                            </Badge>
                                        ))}
                                    {permForm.data.role !== 'super_admin' &&
                                        permForm.data.modules.length === 0 && (
                                            <span className="text-[12.5px] text-rose-600">
                                                Tidak ada modul yang diizinkan untuk role ini.
                                            </span>
                                        )}
                                </div>
                            </div>

                            <div className="flex items-center justify-between gap-3 pt-1">
                                <p className="flex items-center gap-1.5 text-[12px] text-slate-500">
                                    <Lock className="h-3.5 w-3.5" />
                                    <span>
                                        File transfer bank &amp; data sensitif mentah tetap dibatasi kebijakan keamanan inti.
                                    </span>
                                </p>
                                <Button
                                    type="submit"
                                    disabled={
                                        permForm.processing || permForm.data.role === 'super_admin'
                                    }
                                >
                                    Simpan Permission Role
                                </Button>
                            </div>
                        </form>
                    </Card>

                    {/* Ringkasan Matrix per Role */}
                    <Card>
                        <CardHeader
                            title="Ringkasan Akses Role"
                            description="Klik salah satu role untuk langsung mengedit modulnya."
                        />
                        <div className="divide-y divide-slate-100">
                            {roleOptions.map((r) => {
                                const count = (rolePermissions[r.value] ?? []).length;
                                const isSelected = permForm.data.role === r.value;
                                return (
                                    <button
                                        key={r.value}
                                        type="button"
                                        onClick={() => handlePermRoleChange(r.value)}
                                        className={`flex w-full items-center justify-between px-5 py-3.5 text-left transition-colors ${
                                            isSelected ? 'bg-teal-50/70' : 'hover:bg-slate-50'
                                        }`}
                                    >
                                        <div>
                                            <Badge tone={roleBadgeTone(r.value)}>{r.label}</Badge>
                                            <p className="mt-1 text-[11.5px] text-slate-500">
                                                {r.value === 'super_admin'
                                                    ? 'Akses penuh permanen'
                                                    : `${count} dari ${moduleOptions.length} modul`}
                                            </p>
                                        </div>
                                        <span className="text-[12px] font-medium text-teal-700">
                                            {isSelected ? 'Dipilih' : 'Atur'}
                                        </span>
                                    </button>
                                );
                            })}
                        </div>
                    </Card>
                </div>
            )}

            {/* Modal: Atur Gaji Karyawan */}
            <Modal
                open={salaryTarget !== null}
                onClose={() => setSalaryTarget(null)}
                title={`Atur Gaji — ${salaryTarget?.full_name ?? ''}`}
                description="Riwayat gaji lama tetap tersimpan otomatis dan ditutup pada tanggal sebelum tanggal berlaku baru."
            >
                <form
                    onSubmit={(e) => {
                        e.preventDefault();
                        if (!salaryTarget) return;
                        salaryForm.post(route('settings.salaries.store', salaryTarget.id), {
                            onSuccess: () => setSalaryTarget(null),
                        });
                    }}
                    className="space-y-4"
                >
                    <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
                        <Field label="Gaji Pokok (Rp)" error={salaryForm.errors.base_salary_idr} required>
                            <input
                                type="number"
                                min={0}
                                className={inputClass}
                                value={salaryForm.data.base_salary_idr}
                                onChange={(e) => salaryForm.setData('base_salary_idr', e.target.value)}
                                required
                            />
                        </Field>
                        <Field label="Tunjangan Jabatan (Rp)" error={salaryForm.errors.tunj_jab_idr}>
                            <input
                                type="number"
                                min={0}
                                className={inputClass}
                                value={salaryForm.data.tunj_jab_idr}
                                onChange={(e) => salaryForm.setData('tunj_jab_idr', e.target.value)}
                            />
                        </Field>
                    </div>
                    <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
                        <Field label="Uang Makan / Hari (Rp)" error={salaryForm.errors.meal_allowance_per_day_idr}>
                            <input
                                type="number"
                                min={0}
                                className={inputClass}
                                value={salaryForm.data.meal_allowance_per_day_idr}
                                onChange={(e) =>
                                    salaryForm.setData('meal_allowance_per_day_idr', e.target.value)
                                }
                            />
                        </Field>
                        <Field
                            label="Uang Transport / Hari (Rp)"
                            error={salaryForm.errors.transport_allowance_per_day_idr}
                        >
                            <input
                                type="number"
                                min={0}
                                className={inputClass}
                                value={salaryForm.data.transport_allowance_per_day_idr}
                                onChange={(e) =>
                                    salaryForm.setData('transport_allowance_per_day_idr', e.target.value)
                                }
                            />
                        </Field>
                    </div>
                    <Field label="Berlaku Mulai" error={salaryForm.errors.effective_date} required>
                        <input
                            type="date"
                            className={inputClass}
                            value={salaryForm.data.effective_date}
                            onChange={(e) => salaryForm.setData('effective_date', e.target.value)}
                            required
                        />
                    </Field>
                    <Field label="Catatan Perubahan" error={salaryForm.errors.notes}>
                        <input
                            type="text"
                            className={inputClass}
                            value={salaryForm.data.notes}
                            onChange={(e) => salaryForm.setData('notes', e.target.value)}
                            placeholder="Mis. Kenaikan tahunan 2027 / promosi"
                        />
                    </Field>
                    <div className="flex justify-end gap-2 pt-2">
                        <Button variant="secondary" onClick={() => setSalaryTarget(null)}>
                            Batal
                        </Button>
                        <Button type="submit" disabled={salaryForm.processing}>
                            Simpan Riwayat Gaji
                        </Button>
                    </div>
                </form>
            </Modal>

            {/* Modal: Riwayat Gaji */}
            <Modal
                open={historyTarget !== null}
                onClose={() => setHistoryTarget(null)}
                title={`Riwayat Gaji — ${historyTarget?.full_name ?? ''}`}
                maxWidth="xl"
            >
                <div className="overflow-x-auto">
                    <table className="w-full text-left text-[12.5px]">
                        <thead className="border-b border-slate-100 bg-slate-50 text-[11px] font-semibold text-slate-500 uppercase">
                            <tr>
                                <th className="px-3 py-2">Berlaku</th>
                                <th className="px-3 py-2 text-right">Gaji Pokok</th>
                                <th className="px-3 py-2 text-right">Tunj. Jab</th>
                                <th className="px-3 py-2">Catatan</th>
                                <th className="px-3 py-2">Status</th>
                            </tr>
                        </thead>
                        <tbody className="divide-y divide-slate-100">
                            {historyTarget?.salary_history.map((s) => (
                                <tr key={s.id}>
                                    <td className="px-3 py-2 whitespace-nowrap text-slate-600">
                                        {formatDateId(s.effective_date)}
                                        {s.end_date ? ` – ${formatDateId(s.end_date)}` : ''}
                                    </td>
                                    <td className="px-3 py-2 text-right font-semibold whitespace-nowrap tabular-nums">
                                        {formatRupiah(s.base_salary_idr)}
                                    </td>
                                    <td className="px-3 py-2 text-right whitespace-nowrap tabular-nums">
                                        {formatRupiah(s.tunj_jab_idr)}
                                    </td>
                                    <td className="px-3 py-2 text-slate-500">{s.notes || '—'}</td>
                                    <td className="px-3 py-2">
                                        <Badge tone={s.is_active ? 'success' : 'neutral'}>
                                            {s.is_active ? 'Aktif' : 'Arsip'}
                                        </Badge>
                                    </td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </div>
            </Modal>

            {/* Modal: Profil PTKP & BPJS */}
            <Modal
                open={taxTarget !== null}
                onClose={() => setTaxTarget(null)}
                title={`Profil PTKP & BPJS — ${taxTarget?.full_name ?? ''}`}
            >
                <form
                    onSubmit={(e) => {
                        e.preventDefault();
                        if (!taxTarget) return;
                        taxForm.post(route('settings.tax-bpjs.store', taxTarget.id), {
                            onSuccess: () => setTaxTarget(null),
                        });
                    }}
                    className="space-y-4"
                >
                    <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
                        <Field label="Status PTKP" error={taxForm.errors.ptkp_status} required>
                            <select
                                className={inputClass}
                                value={taxForm.data.ptkp_status}
                                onChange={(e) => taxForm.setData('ptkp_status', e.target.value)}
                            >
                                {ptkpStatuses.map((s) => (
                                    <option key={s} value={s}>
                                        {s}
                                    </option>
                                ))}
                            </select>
                        </Field>
                        <Field label="Tarif JKK (%)" error={taxForm.errors.bpjs_jkk_rate_percent} required>
                            <input
                                type="number"
                                step="0.01"
                                min={0}
                                max={5}
                                className={inputClass}
                                value={taxForm.data.bpjs_jkk_rate_percent}
                                onChange={(e) => taxForm.setData('bpjs_jkk_rate_percent', e.target.value)}
                                required
                            />
                        </Field>
                    </div>
                    <div className="space-y-2 rounded-lg bg-slate-50 p-3.5 text-[13px]">
                        <label className="flex items-center gap-2">
                            <input
                                type="checkbox"
                                className="h-4 w-4 rounded border-slate-300 text-[#0d9488]"
                                checked={taxForm.data.bpjs_kes_active}
                                onChange={(e) => taxForm.setData('bpjs_kes_active', e.target.checked)}
                            />
                            <span>BPJS Kesehatan aktif</span>
                        </label>
                        <label className="flex items-center gap-2">
                            <input
                                type="checkbox"
                                className="h-4 w-4 rounded border-slate-300 text-[#0d9488]"
                                checked={taxForm.data.bpjs_tk_active}
                                onChange={(e) => taxForm.setData('bpjs_tk_active', e.target.checked)}
                            />
                            <span>BPJS Ketenagakerjaan (JHT/JKK/JKM) aktif</span>
                        </label>
                        <label className="flex items-center gap-2">
                            <input
                                type="checkbox"
                                className="h-4 w-4 rounded border-slate-300 text-[#0d9488]"
                                checked={taxForm.data.bpjs_jp_active}
                                onChange={(e) => taxForm.setData('bpjs_jp_active', e.target.checked)}
                            />
                            <span>Jaminan Pensiun (JP) aktif</span>
                        </label>
                    </div>
                    <Field label="Berlaku Mulai" error={taxForm.errors.effective_date} required>
                        <input
                            type="date"
                            className={inputClass}
                            value={taxForm.data.effective_date}
                            onChange={(e) => taxForm.setData('effective_date', e.target.value)}
                            required
                        />
                    </Field>
                    <div className="flex justify-end gap-2 pt-2">
                        <Button variant="secondary" onClick={() => setTaxTarget(null)}>
                            Batal
                        </Button>
                        <Button type="submit" disabled={taxForm.processing}>
                            Simpan Profil
                        </Button>
                    </div>
                </form>
            </Modal>

            {/* Modal: Tunjangan Daerah per Wilayah/Site */}
            <Modal
                open={allowanceModal}
                onClose={() => setAllowanceModal(false)}
                title="Simpan Tunjangan Daerah / Wilayah"
                description="Isi Site jika ingin tarif khusus untuk satu site tertentu (mengalahkan tarif wilayah)."
            >
                <form
                    onSubmit={(e) => {
                        e.preventDefault();
                        allowanceForm.post(route('settings.regional-allowances.store'), {
                            onSuccess: () => setAllowanceModal(false),
                        });
                    }}
                    className="space-y-4"
                >
                    <Field label="Wilayah" error={allowanceForm.errors.region_id} required>
                        <select
                            className={inputClass}
                            value={allowanceForm.data.region_id}
                            onChange={(e) =>
                                allowanceForm.setData({
                                    ...allowanceForm.data,
                                    region_id: e.target.value,
                                    site_id: '',
                                })
                            }
                            required
                        >
                            {regions.map((r) => (
                                <option key={r.id} value={r.id}>
                                    {r.name}
                                </option>
                            ))}
                        </select>
                    </Field>
                    <Field label="Site (Opsional)" error={allowanceForm.errors.site_id}>
                        <select
                            className={inputClass}
                            value={allowanceForm.data.site_id}
                            onChange={(e) => allowanceForm.setData('site_id', e.target.value)}
                        >
                            <option value="">Semua site dalam wilayah ini</option>
                            {allowanceSites.map((s) => (
                                <option key={s.id} value={s.id}>
                                    {s.name}
                                </option>
                            ))}
                        </select>
                    </Field>
                    <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
                        <Field label="Nominal per Bulan (Rp)" error={allowanceForm.errors.amount_idr} required>
                            <input
                                type="number"
                                min={0}
                                className={inputClass}
                                value={allowanceForm.data.amount_idr}
                                onChange={(e) => allowanceForm.setData('amount_idr', e.target.value)}
                                required
                            />
                        </Field>
                        <Field label="Berlaku Mulai" error={allowanceForm.errors.effective_date} required>
                            <input
                                type="date"
                                className={inputClass}
                                value={allowanceForm.data.effective_date}
                                onChange={(e) => allowanceForm.setData('effective_date', e.target.value)}
                                required
                            />
                        </Field>
                    </div>
                    <Field label="Catatan" error={allowanceForm.errors.notes}>
                        <input
                            type="text"
                            className={inputClass}
                            value={allowanceForm.data.notes}
                            onChange={(e) => allowanceForm.setData('notes', e.target.value)}
                            placeholder="Mis. Tunjangan kemahalan 2027"
                        />
                    </Field>
                    <div className="flex justify-end gap-2 pt-2">
                        <Button variant="secondary" onClick={() => setAllowanceModal(false)}>
                            Batal
                        </Button>
                        <Button type="submit" disabled={allowanceForm.processing}>
                            Simpan Tunjangan
                        </Button>
                    </div>
                </form>
            </Modal>

            {/* Modal: Tambah / Edit Pengguna & Role */}
            {canManageUsers && (
                <Modal
                    open={userModalOpen}
                    onClose={() => setUserModalOpen(false)}
                    title={editingUser ? `Ubah Akun — ${editingUser.name}` : 'Tambah Pengguna Baru'}
                    maxWidth="xl"
                >
                    <form
                        onSubmit={(e) => {
                            e.preventDefault();
                            if (editingUser) {
                                userForm.put(route('users.update', editingUser.id), {
                                    onSuccess: () => setUserModalOpen(false),
                                });
                            } else {
                                userForm.post(route('users.store'), {
                                    onSuccess: () => setUserModalOpen(false),
                                });
                            }
                        }}
                        className="space-y-4"
                    >
                        <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
                            <Field label="Nama Lengkap" error={userForm.errors.name} required>
                                <input
                                    type="text"
                                    className={inputClass}
                                    value={userForm.data.name}
                                    onChange={(e) => userForm.setData('name', e.target.value)}
                                    required
                                />
                            </Field>
                            <Field label="Email Login" error={userForm.errors.email} required>
                                <input
                                    type="email"
                                    className={inputClass}
                                    value={userForm.data.email}
                                    onChange={(e) => userForm.setData('email', e.target.value)}
                                    required
                                />
                            </Field>
                        </div>
                        <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
                            <Field label="Role" error={userForm.errors.role} required>
                                <select
                                    className={inputClass}
                                    value={userForm.data.role}
                                    onChange={(e) => userForm.setData('role', e.target.value)}
                                >
                                    {roleOptions.map((r) => (
                                        <option key={r.value} value={r.value}>
                                            {r.label}
                                        </option>
                                    ))}
                                </select>
                            </Field>
                            <Field
                                label={editingUser ? 'Reset Password (Opsional)' : 'Password Awal'}
                                error={userForm.errors.password}
                                required={!editingUser}
                            >
                                <input
                                    type="password"
                                    className={inputClass}
                                    value={userForm.data.password}
                                    onChange={(e) => userForm.setData('password', e.target.value)}
                                    required={!editingUser}
                                />
                            </Field>
                        </div>
                        <Field label="Tautkan ke Data Karyawan (Opsional)" error={userForm.errors.employee_id}>
                            <select
                                className={inputClass}
                                value={userForm.data.employee_id}
                                onChange={(e) => userForm.setData('employee_id', e.target.value)}
                            >
                                <option value="">Tidak ditautkan</option>
                                {employeeOptions.map((emp) => (
                                    <option key={emp.id} value={emp.id}>
                                        {emp.employee_number} — {emp.full_name}
                                    </option>
                                ))}
                            </select>
                        </Field>

                        {(userForm.data.role === 'control_room' || userForm.data.role === 'command_center') && (
                            <div className="space-y-3 rounded-xl border border-amber-200 bg-amber-50/50 p-4">
                                <p className="text-[12.5px] font-semibold text-amber-900">
                                    Cakupan Wilayah &amp; Site (Control Room / Command Center)
                                </p>
                                <div>
                                    <p className="mb-1.5 text-[11.5px] font-medium text-slate-600">Wilayah</p>
                                    <div className="flex flex-wrap gap-2">
                                        {regions.map((r) => (
                                            <label
                                                key={r.id}
                                                className="inline-flex items-center gap-1.5 rounded-md bg-white px-2.5 py-1 text-[12px] ring-1 ring-slate-200"
                                            >
                                                <input
                                                    type="checkbox"
                                                    checked={userForm.data.region_ids.includes(r.id)}
                                                    onChange={() => toggleScopeId('region_ids', r.id)}
                                                />
                                                <span>{r.name}</span>
                                            </label>
                                        ))}
                                    </div>
                                </div>
                                <div>
                                    <p className="mb-1.5 text-[11.5px] font-medium text-slate-600">Site Spesifik</p>
                                    <div className="flex flex-wrap gap-2">
                                        {sites.map((s) => (
                                            <label
                                                key={s.id}
                                                className="inline-flex items-center gap-1.5 rounded-md bg-white px-2.5 py-1 text-[12px] ring-1 ring-slate-200"
                                            >
                                                <input
                                                    type="checkbox"
                                                    checked={userForm.data.site_ids.includes(s.id)}
                                                    onChange={() => toggleScopeId('site_ids', s.id)}
                                                />
                                                <span>{s.name}</span>
                                            </label>
                                        ))}
                                    </div>
                                </div>
                            </div>
                        )}

                        {userForm.data.role !== 'super_admin' && (
                            <div className="space-y-3 rounded-xl border border-teal-200 bg-teal-50/40 p-4">
                                <label className="flex items-start gap-2.5 text-[13px] text-slate-800">
                                    <input
                                        type="checkbox"
                                        className="mt-0.5 h-4 w-4 rounded border-slate-300 text-[#0d9488]"
                                        checked={userForm.data.use_custom_permissions}
                                        onChange={(e) => {
                                            const checked = e.target.checked;
                                            userForm.setData({
                                                ...userForm.data,
                                                use_custom_permissions: checked,
                                                custom_modules: checked
                                                    ? userForm.data.custom_modules.length > 0
                                                        ? userForm.data.custom_modules
                                                        : (rolePermissions[userForm.data.role] ?? [])
                                                    : [],
                                            });
                                        }}
                                    />
                                    <span>
                                        <strong className="font-semibold">
                                            Permission modul khusus pengguna ini
                                        </strong>
                                        <span className="block text-[12px] text-slate-500">
                                            Aktifkan bila akun ini butuh akses modul berbeda dari default role{' '}
                                            {userForm.data.role}.
                                        </span>
                                    </span>
                                </label>

                                {userForm.data.use_custom_permissions && (
                                    <MultiSelectComboBox
                                        options={moduleOptions}
                                        value={userForm.data.custom_modules}
                                        onChange={(next) =>
                                            userForm.setData('custom_modules', next)
                                        }
                                        placeholder="Pilih modul untuk pengguna ini..."
                                    />
                                )}
                            </div>
                        )}

                        <div className="flex flex-wrap gap-5 text-[13px] text-slate-700">
                            <label className="flex items-center gap-2">
                                <input
                                    type="checkbox"
                                    checked={userForm.data.is_active}
                                    onChange={(e) => userForm.setData('is_active', e.target.checked)}
                                />
                                <span>Akun aktif</span>
                            </label>
                            <label className="flex items-center gap-2">
                                <input
                                    type="checkbox"
                                    checked={userForm.data.must_change_password}
                                    onChange={(e) =>
                                        userForm.setData('must_change_password', e.target.checked)
                                    }
                                />
                                <span>Wajib ganti password saat login berikutnya</span>
                            </label>
                        </div>

                        <div className="flex justify-end gap-2 pt-2">
                            <Button variant="secondary" onClick={() => setUserModalOpen(false)}>
                                Batal
                            </Button>
                            <Button type="submit" disabled={userForm.processing}>
                                {editingUser ? 'Simpan Perubahan' : 'Buat Akun'}
                            </Button>
                        </div>
                    </form>
                </Modal>
            )}
        </AppLayout>
    );
}
