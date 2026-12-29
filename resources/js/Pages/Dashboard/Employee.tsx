import { useEffect, useState } from 'react';
import { Link, usePage } from '@inertiajs/react';
import {
    Building2,
    Calendar,
    CalendarDays,
    Camera,
    ChevronRight,
    Clock,
    FileText,
    MapPin,
    Megaphone,
    Shield,
    User as UserIcon,
    UserCheck,
    Wrench,
} from 'lucide-react';
import AppLayout from '@/Layouts/AppLayout';
import { Badge, Card } from '@/Components/UI';
import { employeeStatusTone, formatDateId, formatPeriodId, formatRupiah } from '@/lib/format';
import type { Employee, SharedProps } from '@/types';

interface EmployeeSummary {
    today: string;
    clock_in_at: string | null;
    clock_out_at: string | null;
    leave_available_days: number | null;
    pending_leaves_count: number;
    latest_payslip_month: string | null;
    latest_payslip_net_idr: number | null;
}

export default function DashboardEmployee({
    employee,
    summary,
}: {
    employee: Employee | null;
    summary?: EmployeeSummary | null;
}) {
    const { auth } = usePage<SharedProps>().props;
    const allowed = auth.user?.allowed_modules;
    const hasModule = (key: string) => !allowed || allowed.includes(key);

    const [nowClock, setNowClock] = useState('');
    useEffect(() => {
        const tick = () => {
            setNowClock(
                new Date().toLocaleTimeString('id-ID', {
                    timeZone: 'Asia/Jakarta',
                    hour: '2-digit',
                    minute: '2-digit',
                }),
            );
        };
        tick();
        const timer = setInterval(tick, 15000);
        return () => clearInterval(timer);
    }, []);

    if (!employee) {
        return (
            <AppLayout title="Beranda">
                <Card className="p-8 text-center">
                    <p className="text-[14px] text-slate-600">
                        Akun Anda belum terhubung dengan data kepegawaian. Silakan hubungi tim HR.
                    </p>
                </Card>
            </AppLayout>
        );
    }

    const firstName = employee.full_name.replace(/^\[CONTOH\]\s*/i, '').split(' ')[0];

    const quickActions = [
        {
            key: 'attendance_self',
            label: 'Absensi',
            href: route('attendance.clock'),
            icon: Camera,
            color: 'bg-teal-50 text-teal-700',
        },
        {
            key: 'leaves',
            label: 'Cuti & Izin',
            href: route('leaves.index'),
            icon: CalendarDays,
            color: 'bg-sky-50 text-sky-700',
        },
        {
            key: 'overtimes',
            label: 'Lembur',
            href: route('overtimes.index'),
            icon: Clock,
            color: 'bg-amber-50 text-amber-700',
        },
        {
            key: 'payslips',
            label: 'Slip Gaji',
            href: route('payslips.index'),
            icon: FileText,
            color: 'bg-emerald-50 text-emerald-700',
        },
        {
            key: 'rosters',
            label: 'Jadwal',
            href: route('rosters.index'),
            icon: Calendar,
            color: 'bg-indigo-50 text-indigo-700',
        },
        {
            key: 'corrections',
            label: 'Koreksi',
            href: route('corrections.index'),
            icon: Wrench,
            color: 'bg-orange-50 text-orange-700',
        },
        {
            key: 'ess_announcements',
            label: 'Info HR',
            href: route('ess.announcements'),
            icon: Megaphone,
            color: 'bg-rose-50 text-rose-700',
        },
        {
            key: 'profile',
            label: 'Profil',
            href: route('profile.show'),
            icon: UserIcon,
            color: 'bg-slate-100 text-slate-700',
        },
    ].filter((item) => item.key === 'profile' || hasModule(item.key));

    return (
        <AppLayout
            title="Beranda"
            subtitle="Ringkasan kehadiran, layanan mandiri, dan profil kerja Anda."
        >
            <div className="mx-auto max-w-lg space-y-4 lg:max-w-2xl lg:space-y-5">
                {/* Mobile-first Hero Attendance Card */}
                <div className="overflow-hidden rounded-2xl bg-gradient-to-br from-[#0f2d3e] via-[#133b50] to-[#0d6f6e] p-5 text-white shadow-md">
                    <div className="flex items-start justify-between gap-3">
                        <div className="min-w-0">
                            <p className="text-[12px] font-medium text-teal-200">
                                {summary?.today ? formatDateId(summary.today) : 'Hari ini'} · WIB
                            </p>
                            <h2 className="mt-1 truncate text-[21px] font-bold tracking-tight">
                                Halo, {firstName}
                            </h2>
                            <p className="truncate text-[12.5px] text-slate-200/90">
                                {employee.position?.name ?? '—'} · {employee.active_placement?.site_name ?? 'Kantor Pusat'}
                            </p>
                        </div>
                        <div className="shrink-0 text-right">
                            <p className="font-mono text-[22px] font-bold tracking-tight tabular-nums">
                                {nowClock || '--:--'}
                            </p>
                            <Badge
                                tone={employeeStatusTone(employee.status)}
                                className="mt-1 bg-white/15 text-white ring-white/25"
                            >
                                {employee.status_label}
                            </Badge>
                        </div>
                    </div>

                    {/* Status Masuk / Pulang Hari Ini */}
                    <div className="mt-4 grid grid-cols-2 gap-2.5">
                        <div className="rounded-xl bg-white/10 px-3.5 py-2.5 backdrop-blur-xs">
                            <p className="text-[11px] text-teal-100/85">Absen Masuk</p>
                            <p className="mt-0.5 font-mono text-[16px] font-bold tabular-nums">
                                {summary?.clock_in_at ?? 'Belum'}
                            </p>
                        </div>
                        <div className="rounded-xl bg-white/10 px-3.5 py-2.5 backdrop-blur-xs">
                            <p className="text-[11px] text-teal-100/85">Absen Pulang</p>
                            <p className="mt-0.5 font-mono text-[16px] font-bold tabular-nums">
                                {summary?.clock_out_at ?? 'Belum'}
                            </p>
                        </div>
                    </div>

                    {hasModule('attendance_self') && (
                        <Link
                            href={route('attendance.clock')}
                            className="mt-4 flex min-h-[46px] w-full items-center justify-center gap-2 rounded-xl bg-white px-4 py-2.5 text-[14px] font-bold text-[#0f2d3e] shadow-sm transition active:scale-[0.98] hover:bg-teal-50"
                        >
                            <Camera className="h-4.5 w-4.5 text-[#0d9488]" />
                            <span>
                                {summary?.clock_in_at && !summary?.clock_out_at
                                    ? 'Absen Pulang Sekarang'
                                    : summary?.clock_out_at
                                      ? 'Lihat Absensi Hari Ini'
                                      : 'Absen Masuk Sekarang'}
                            </span>
                        </Link>
                    )}
                </div>

                {/* Quick Actions Grid (Mobile-first thumb tiles) */}
                <Card className="p-4">
                    <p className="mb-3 text-[12px] font-semibold tracking-wider text-slate-500 uppercase">
                        Menu Cepat
                    </p>
                    <div className="grid grid-cols-4 gap-3">
                        {quickActions.map((item) => {
                            const Icon = item.icon;
                            return (
                                <Link
                                    key={item.key}
                                    href={item.href}
                                    className="flex flex-col items-center gap-1.5 rounded-xl py-2 text-center transition active:scale-95 hover:bg-slate-50"
                                >
                                    <div
                                        className={`flex h-12 w-12 items-center justify-center rounded-2xl ${item.color}`}
                                    >
                                        <Icon className="h-5 w-5" />
                                    </div>
                                    <span className="text-[11.5px] font-medium leading-tight text-slate-700">
                                        {item.label}
                                    </span>
                                </Link>
                            );
                        })}
                    </div>
                </Card>

                {/* Ringkasan Cuti & Slip Gaji Terakhir */}
                <div className="grid grid-cols-2 gap-3">
                    {hasModule('leaves') && (
                        <Link href={route('leaves.index')} className="block">
                            <Card className="h-full p-4 transition hover:border-teal-300 active:scale-[0.99]">
                                <p className="text-[11.5px] font-medium text-slate-500">Sisa Cuti Tahunan</p>
                                <p className="mt-1 text-2xl font-bold tabular-nums text-[#0f2d3e]">
                                    {summary?.leave_available_days !== null && summary?.leave_available_days !== undefined
                                        ? `${summary.leave_available_days} hr`
                                        : '—'}
                                </p>
                                <p className="mt-1 text-[11px] text-slate-500">
                                    {(summary?.pending_leaves_count ?? 0) > 0
                                        ? `${summary?.pending_leaves_count} menunggu approval`
                                        : 'Tidak ada antrean'}
                                </p>
                            </Card>
                        </Link>
                    )}

                    {hasModule('payslips') && (
                        <Link href={route('payslips.index')} className="block">
                            <Card className="h-full p-4 transition hover:border-teal-300 active:scale-[0.99]">
                                <p className="text-[11.5px] font-medium text-slate-500">Slip Gaji Terakhir</p>
                                <p className="mt-1 text-[17px] font-bold whitespace-nowrap tabular-nums text-[#0d9488]">
                                    {summary?.latest_payslip_net_idr !== null && summary?.latest_payslip_net_idr !== undefined
                                        ? formatRupiah(summary.latest_payslip_net_idr)
                                        : '—'}
                                </p>
                                <p className="mt-1 truncate text-[11px] text-slate-500">
                                    {summary?.latest_payslip_month
                                        ? formatPeriodId(summary.latest_payslip_month)
                                        : 'Belum tersedia'}
                                </p>
                            </Card>
                        </Link>
                    )}
                </div>

                {/* Informasi Kepegawaian Ringkas */}
                <Card className="divide-y divide-slate-100">
                    <div className="grid grid-cols-1 gap-3.5 p-4 sm:grid-cols-2">
                        <div className="flex items-start gap-3">
                            <Building2 className="mt-0.5 h-4 w-4 shrink-0 text-[#0d9488]" />
                            <div className="min-w-0">
                                <p className="text-[11.5px] text-slate-500">Kantor &amp; Wilayah</p>
                                <p className="truncate text-[13px] font-semibold text-slate-900">
                                    {employee.active_placement?.office_name ?? 'Belum ditempatkan'}
                                </p>
                                <p className="truncate text-[12px] text-slate-500">
                                    {employee.active_placement?.region_name ?? '—'}
                                </p>
                            </div>
                        </div>
                        <div className="flex items-start gap-3">
                            <MapPin className="mt-0.5 h-4 w-4 shrink-0 text-[#0d9488]" />
                            <div className="min-w-0">
                                <p className="text-[11.5px] text-slate-500">Site / Lokasi Tugas</p>
                                <p className="truncate text-[13px] font-semibold text-slate-900">
                                    {employee.active_placement?.site_name ?? 'Kantor Pusat'}
                                </p>
                                <p className="text-[12px] text-slate-500">
                                    Mulai {formatDateId(employee.active_placement?.start_date)}
                                </p>
                            </div>
                        </div>
                        <div className="flex items-start gap-3">
                            <Calendar className="mt-0.5 h-4 w-4 shrink-0 text-[#0d9488]" />
                            <div>
                                <p className="text-[11.5px] text-slate-500">Status Kontrak</p>
                                <p className="text-[13px] font-semibold text-slate-900">
                                    {employee.contract_type}
                                </p>
                                <p className="text-[12px] text-slate-500">
                                    {employee.contract_end_date
                                        ? `s.d. ${formatDateId(employee.contract_end_date)}`
                                        : 'Tidak terbatas'}
                                </p>
                            </div>
                        </div>
                        <div className="flex items-start gap-3">
                            <UserCheck className="mt-0.5 h-4 w-4 shrink-0 text-[#0d9488]" />
                            <div className="min-w-0">
                                <p className="text-[11.5px] text-slate-500">Atasan Langsung</p>
                                <p className="truncate text-[13px] font-semibold text-slate-900">
                                    {employee.direct_supervisor?.full_name ?? '—'}
                                </p>
                            </div>
                        </div>
                    </div>

                    <Link
                        href={route('profile.show')}
                        className="flex items-center justify-between px-4 py-3 text-[13px] font-medium text-slate-700 hover:bg-slate-50"
                    >
                        <span className="flex items-center gap-2">
                            <Shield className="h-4 w-4 text-slate-400" />
                            Lihat Profil Lengkap &amp; Data Tersamar
                        </span>
                        <ChevronRight className="h-4 w-4 text-slate-400" />
                    </Link>
                </Card>
            </div>
        </AppLayout>
    );
}
