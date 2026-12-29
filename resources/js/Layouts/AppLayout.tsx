import React, { useEffect, useLayoutEffect, useRef, useState } from 'react';
import { Head, Link, router, usePage } from '@inertiajs/react';
import {
    Activity,
    ArrowLeftRight,
    Banknote,
    BarChart3,
    Bell,
    Briefcase,
    Building2,
    CalendarDays,
    Camera,
    Clock,
    FileSpreadsheet,
    FileText,
    GitBranch,
    KeyRound,
    LayoutDashboard,
    Lock,
    LogOut,
    MapPin,
    Megaphone,
    Menu,
    Network,
    ShieldCheck,
    Upload,
    User as UserIcon,
    UserCog,
    Users,
    Wrench,
    X,
} from 'lucide-react';
import { Badge, FlashBanner } from '@/Components/UI';
import { cn, roleBadgeTone } from '@/lib/format';
import { toastError, toastSuccess, toastWarning } from '@/lib/swal';
import type { SharedProps } from '@/types';

const SIDEBAR_SCROLL_KEY = 'hris_sidebar_scroll_top';
let savedSidebarScrollTop = 0;

function readSavedSidebarScroll(): number {
    if (savedSidebarScrollTop > 0) return savedSidebarScrollTop;
    if (typeof window === 'undefined') return 0;
    try {
        const raw = window.sessionStorage.getItem(SIDEBAR_SCROLL_KEY);
        const parsed = raw ? Number(raw) : 0;
        return Number.isFinite(parsed) && parsed > 0 ? parsed : 0;
    } catch {
        return 0;
    }
}

function writeSavedSidebarScroll(scrollTop: number): void {
    const safeVal = Math.max(0, Math.round(scrollTop));
    savedSidebarScrollTop = safeVal;
    if (typeof window === 'undefined') return;
    try {
        window.sessionStorage.setItem(SIDEBAR_SCROLL_KEY, String(safeVal));
    } catch {
        // Ignore storage errors (private mode, quota)
    }
}

interface NavItem {
    label: string;
    href: string;
    match: string[];
    icon: React.ComponentType<{ className?: string }>;
    exact?: boolean;
}

interface NavGroup {
    title?: string;
    items: NavItem[];
}

export default function AppLayout({
    title,
    subtitle,
    actions,
    children,
}: {
    title: string;
    subtitle?: string;
    actions?: React.ReactNode;
    children: React.ReactNode;
}) {
    const { auth, flash, app, company } = usePage<SharedProps>().props;
    const user = auth.user;
    const [mobileOpen, setMobileOpen] = useState(false);
    const [dismissedFlash, setDismissedFlash] = useState<string | null>(null);
    const desktopNavRef = useRef<HTMLElement>(null);
    const mobileNavRef = useRef<HTMLElement>(null);

    const lastFlashKeyRef = useRef<string>('');

    useEffect(() => {
        setDismissedFlash(null);
        const key = `${flash.success ?? ''}|${flash.error ?? ''}|${flash.warning ?? ''}`;
        if (!flash.success && !flash.error && !flash.warning) {
            lastFlashKeyRef.current = '';
            return;
        }
        if (lastFlashKeyRef.current === key) return;
        lastFlashKeyRef.current = key;

        if (flash.success) {
            toastSuccess(flash.success);
        } else if (flash.error) {
            toastError(flash.error);
        } else if (flash.warning) {
            toastWarning(flash.warning);
        }
    }, [flash.success, flash.error, flash.warning]);

    const currentUrl = typeof window !== 'undefined' ? window.location.pathname : '';
    const unreadCount = user?.unread_notifications_count ?? 0;

    const hasModule = (key: string) =>
        !user?.allowed_modules || user.allowed_modules.includes(key);

    const navGroups: NavGroup[] = [];

    const mainItems: NavItem[] = [];
    if (hasModule('dashboard')) {
        mainItems.push({
            label: 'Dashboard',
            href: route('dashboard'),
            match: ['/dashboard'],
            icon: LayoutDashboard,
        });
    }
    if (user?.role === 'teknisi_cam_gps') {
        mainItems.push({
            label: 'Profil Saya',
            href: route('profile.show'),
            match: ['/profil-saya'],
            icon: UserIcon,
        });
    } else if (hasModule('employees')) {
        mainItems.push({
            label: 'Data Karyawan',
            href: route('employees.index'),
            match: ['/karyawan'],
            icon: Users,
        });
    }
    if (mainItems.length > 0) {
        navGroups.push({ items: mainItems });
    }

    // Grup Absensi & Shift (Tahap 2)
    const attendanceItems: NavItem[] = [];
    if (user?.employee_id && hasModule('attendance_self')) {
        attendanceItems.push({
            label: 'Absensi Mandiri',
            href: route('attendance.clock'),
            match: ['/absensi'],
            icon: Camera,
            exact: true,
        });
    }
    if (user && user.role !== 'teknisi_cam_gps' && hasModule('attendance_monitoring')) {
        attendanceItems.push({
            label: 'Monitoring Kehadiran',
            href: route('attendance.monitoring'),
            match: ['/absensi/monitoring'],
            icon: Activity,
        });
    }
    if (hasModule('rosters')) {
        attendanceItems.push({
            label: 'Jadwal / Roster',
            href: route('rosters.index'),
            match: ['/absensi/jadwal'],
            icon: CalendarDays,
        });
    }
    if (user && user.role !== 'teknisi_cam_gps' && hasModule('shifts')) {
        attendanceItems.push({
            label: 'Master Shift',
            href: route('shifts.index'),
            match: ['/absensi/shift'],
            icon: Clock,
        });
    }
    if (hasModule('corrections')) {
        attendanceItems.push({
            label: 'Koreksi Absensi',
            href: route('corrections.index'),
            match: ['/absensi/koreksi'],
            icon: Wrench,
        });
    }
    if (hasModule('shift_swaps')) {
        attendanceItems.push({
            label: 'Tukar Shift',
            href: route('shift-swaps.index'),
            match: ['/absensi/tukar-shift'],
            icon: ArrowLeftRight,
        });
    }
    if (user && user.role !== 'teknisi_cam_gps' && hasModule('attendance_recap')) {
        attendanceItems.push({
            label: 'Rekap & Ekspor Excel',
            href: route('attendance.recap'),
            match: ['/absensi/rekap'],
            icon: FileSpreadsheet,
        });
    }
    if (attendanceItems.length > 0) {
        navGroups.push({
            title: 'Absensi & Shift',
            items: attendanceItems,
        });
    }

    // Grup Cuti & Lembur (Tahap 3)
    const leaveItems: NavItem[] = [];
    if (hasModule('leaves')) {
        leaveItems.push({
            label: 'Cuti, Izin & Sakit',
            href: route('leaves.index'),
            match: ['/cuti'],
            icon: CalendarDays,
            exact: true,
        });
    }
    if (hasModule('leave_calendar')) {
        leaveItems.push({
            label: 'Kalender Tim',
            href: route('leaves.calendar'),
            match: ['/cuti/kalender-tim'],
            icon: Users,
        });
    }
    if (hasModule('overtimes')) {
        leaveItems.push({
            label: 'Lembur',
            href: route('overtimes.index'),
            match: ['/lembur'],
            icon: Clock,
        });
    }
    if (hasModule('holidays')) {
        leaveItems.push({
            label: 'Hari Libur',
            href: route('holidays.index'),
            match: ['/cuti/hari-libur'],
            icon: CalendarDays,
        });
    }
    if (user && user.role !== 'teknisi_cam_gps' && hasModule('leave_types')) {
        leaveItems.push({
            label: 'Jenis Cuti & Izin',
            href: route('leave-types.index'),
            match: ['/cuti/jenis'],
            icon: Network,
        });
    }
    if (leaveItems.length > 0) {
        navGroups.push({
            title: 'Cuti & Lembur',
            items: leaveItems,
        });
    }

    // Grup Payroll & Keuangan (Tahap 4 & 5 — dikontrol permission modul)
    const financeItems: NavItem[] = [];
    if (hasModule('payroll')) {
        financeItems.push({
            label: 'Payroll',
            href: route('payroll.index'),
            match: ['/payroll'],
            icon: Banknote,
        });
    }
    if (hasModule('reports')) {
        financeItems.push({
            label: 'Laporan',
            href: route('reports.index'),
            match: ['/laporan'],
            icon: BarChart3,
        });
    }
    if (hasModule('imports')) {
        financeItems.push({
            label: 'Impor Excel',
            href: route('imports.index'),
            match: ['/impor'],
            icon: Upload,
        });
    }
    if (financeItems.length > 0) {
        navGroups.push({
            title: hasModule('payroll') ? 'Payroll & Keuangan' : 'Laporan',
            items: financeItems,
        });
    }

    // Grup Layanan Mandiri (ESS — Tahap 4 & 5)
    const essItems: NavItem[] = [];
    if (user?.employee_id && hasModule('payslips')) {
        essItems.push({
            label: 'Slip Gaji Saya',
            href: route('payslips.index'),
            match: ['/slip-gaji'],
            icon: FileText,
        });
    }
    if (hasModule('ess_profile')) {
        essItems.push({
            label: 'Koreksi Data Pribadi',
            href: route('ess.profile-requests'),
            match: ['/koreksi-profil'],
            icon: UserIcon,
        });
    }
    if (hasModule('ess_announcements')) {
        essItems.push({
            label: 'Pengumuman & Dokumen',
            href: route('ess.announcements'),
            match: ['/pengumuman'],
            icon: Megaphone,
        });
    }
    if (essItems.length > 0) {
        navGroups.push({
            title: 'Layanan Mandiri',
            items: essItems,
        });
    }

    if (user && user.role !== 'teknisi_cam_gps' && hasModule('organization')) {
        navGroups.push({
            title: 'Master Organisasi',
            items: [
                {
                    label: 'Kantor',
                    href: route('offices.index'),
                    match: ['/organisasi/kantor'],
                    icon: Building2,
                },
                {
                    label: 'Wilayah',
                    href: route('regions.index'),
                    match: ['/organisasi/wilayah'],
                    icon: GitBranch,
                },
                {
                    label: 'Site & Lokasi',
                    href: route('sites.index'),
                    match: ['/organisasi/site'],
                    icon: MapPin,
                },
                {
                    label: 'Departemen',
                    href: route('departments.index'),
                    match: ['/organisasi/departemen'],
                    icon: Network,
                },
                {
                    label: 'Jabatan',
                    href: route('positions.index'),
                    match: ['/organisasi/jabatan'],
                    icon: Briefcase,
                },
            ],
        });
    }

    const adminItems: NavItem[] = [];
    if (hasModule('settings') || user?.permissions.can_manage_users) {
        adminItems.push({
            label: user?.permissions.can_manage_users ? 'Pengaturan (Gaji, Role & Izin)' : 'Pengaturan Gaji',
            href: route('settings.index'),
            match: ['/pengaturan', '/pengguna'],
            icon: UserCog,
        });
    }
    if (hasModule('audit_logs')) {
        adminItems.push({
            label: 'Audit Log',
            href: route('audit-logs.index'),
            match: ['/audit-log'],
            icon: ShieldCheck,
        });
    }
    if (hasModule('two_factor')) {
        adminItems.push({
            label: 'Keamanan 2FA',
            href: route('2fa.show'),
            match: ['/keamanan/2fa'],
            icon: Lock,
        });
    }
    if (adminItems.length > 0) {
        navGroups.push({
            title: 'Pengaturan & Audit',
            items: adminItems,
        });
    }

    const isActive = (item: NavItem) =>
        item.match.some((p) => (item.exact ? currentUrl === p : currentUrl === p || currentUrl.startsWith(p + '/')));

    useLayoutEffect(() => {
        const nav = desktopNavRef.current;
        if (!nav) return;

        const targetScroll = readSavedSidebarScroll();
        if (targetScroll > 0) {
            nav.scrollTop = targetScroll;
        }

        // Pastikan item aktif selalu terlihat bila user masuk langsung ke URL bagian bawah
        const activeLink = nav.querySelector<HTMLElement>('[data-sidebar-active="true"]');
        if (activeLink) {
            const navRect = nav.getBoundingClientRect();
            const linkRect = activeLink.getBoundingClientRect();
            if (linkRect.top < navRect.top || linkRect.bottom > navRect.bottom) {
                activeLink.scrollIntoView({ block: 'nearest' });
                writeSavedSidebarScroll(nav.scrollTop);
            }
        }
    }, [currentUrl]);

    useLayoutEffect(() => {
        if (!mobileOpen) return;
        const nav = mobileNavRef.current;
        if (!nav) return;
        const targetScroll = readSavedSidebarScroll();
        if (targetScroll > 0) {
            nav.scrollTop = targetScroll;
        }
    }, [mobileOpen]);

    const handleLogout = () => {
        writeSavedSidebarScroll(0);
        router.post(route('logout'));
    };

    const flashKey = `${flash.success ?? ''}|${flash.error ?? ''}|${flash.warning ?? ''}`;
    const showError = flash.error && dismissedFlash !== flashKey;
    const showWarning = flash.warning && dismissedFlash !== flashKey;

    const renderSidebarContent = (navRef: React.RefObject<HTMLElement | null>) => (
        <div className="flex h-full flex-col bg-[#0f2d3e] text-slate-200">
            {/* Brand */}
            <div className="flex h-16 shrink-0 items-center justify-between border-b border-white/10 px-5">
                <Link
                    href={route('dashboard')}
                    onClick={() => {
                        writeSavedSidebarScroll(0);
                        setMobileOpen(false);
                    }}
                    className="flex min-w-0 items-center gap-2.5"
                >
                    {company?.logo_url ? (
                        <img
                            src={company.logo_url}
                            alt={company.name}
                            className="h-9 w-9 shrink-0 rounded-lg bg-white object-contain p-0.5 shadow-sm"
                        />
                    ) : (
                        <div className="flex h-8 w-8 shrink-0 items-center justify-center rounded-lg bg-[#0d9488] text-white shadow-sm">
                            <Building2 className="h-4 w-4" />
                        </div>
                    )}
                    <div className="min-w-0 leading-tight">
                        <p className="truncate text-[13.5px] font-bold tracking-tight text-white">
                            {company?.name || 'HRIS Internal'}
                        </p>
                        <p className="truncate text-[10.5px] font-medium tracking-wider text-teal-300/90 uppercase">
                            HRIS Internal
                        </p>
                    </div>
                </Link>
                <button
                    type="button"
                    onClick={() => setMobileOpen(false)}
                    className="rounded-lg p-1.5 text-slate-300 hover:bg-white/10 lg:hidden"
                    aria-label="Tutup navigasi"
                >
                    <X className="h-5 w-5" />
                </button>
            </div>

            {/* Navigation */}
            <nav
                ref={navRef}
                onScroll={(e) => writeSavedSidebarScroll(e.currentTarget.scrollTop)}
                className="flex-1 space-y-5 overflow-y-auto px-3 py-4"
                aria-label="Menu Utama"
            >
                {navGroups.map((group, gIdx) => (
                    <div key={gIdx}>
                        {group.title && (
                            <p className="mb-1.5 px-3 text-[10.5px] font-semibold tracking-widest text-slate-400 uppercase">
                                {group.title}
                            </p>
                        )}
                        <div className="space-y-0.5">
                            {group.items.map((item) => {
                                const Icon = item.icon;
                                const active = isActive(item);
                                return (
                                    <Link
                                        key={item.href}
                                        href={item.href}
                                        data-sidebar-active={active ? 'true' : undefined}
                                        onClick={() => {
                                            if (navRef.current) {
                                                writeSavedSidebarScroll(navRef.current.scrollTop);
                                            }
                                            setMobileOpen(false);
                                        }}
                                        className={cn(
                                            'flex items-center gap-3 rounded-lg px-3 py-2 text-[13.5px] font-medium transition-colors',
                                            active
                                                ? 'bg-white/12 text-white'
                                                : 'text-slate-300 hover:bg-white/7 hover:text-white',
                                        )}
                                    >
                                        <Icon
                                            className={cn(
                                                'h-4 w-4 shrink-0',
                                                active ? 'text-teal-300' : 'text-slate-400',
                                            )}
                                        />
                                        <span>{item.label}</span>
                                    </Link>
                                );
                            })}
                        </div>
                    </div>
                ))}
            </nav>

            {/* User footer */}
            {user && (
                <div className="shrink-0 border-t border-white/10 p-3">
                    <div className="rounded-xl bg-white/6 p-3">
                        <div className="min-w-0">
                            <p className="truncate text-[13px] font-semibold text-white">{user.name}</p>
                            <p className="truncate text-[11.5px] text-slate-300">{user.email}</p>
                        </div>
                        <div className="mt-2.5 flex items-center justify-between gap-2">
                            <span className="inline-flex items-center rounded bg-teal-500/20 px-2 py-0.5 text-[11px] font-medium text-teal-200">
                                {user.role_label}
                            </span>
                            <div className="flex items-center gap-1">
                                <Link
                                    href={route('password.edit')}
                                    className="rounded-md p-1.5 text-slate-300 transition-colors hover:bg-white/10 hover:text-white"
                                    title="Ganti Password"
                                    aria-label="Ganti Password"
                                >
                                    <KeyRound className="h-3.5 w-3.5" />
                                </Link>
                                <button
                                    type="button"
                                    onClick={handleLogout}
                                    className="rounded-md p-1.5 text-slate-300 transition-colors hover:bg-rose-500/20 hover:text-rose-200"
                                    title="Keluar"
                                    aria-label="Keluar"
                                >
                                    <LogOut className="h-3.5 w-3.5" />
                                </button>
                            </div>
                        </div>
                    </div>
                </div>
            )}
        </div>
    );

    return (
        <>
            <Head title={title} />
            <div className="flex min-h-screen bg-[#f4f6f8]">
                <aside className="fixed inset-y-0 left-0 z-30 hidden w-[252px] lg:block">
                    {renderSidebarContent(desktopNavRef)}
                </aside>

                {mobileOpen && (
                    <div className="fixed inset-0 z-40 lg:hidden">
                        <div
                            className="fixed inset-0 bg-slate-900/50 backdrop-blur-[1px]"
                            onClick={() => setMobileOpen(false)}
                        />
                        <aside className="fixed inset-y-0 left-0 z-50 w-[268px] shadow-2xl">
                            {renderSidebarContent(mobileNavRef)}
                        </aside>
                    </div>
                )}

                <div className="flex min-w-0 flex-1 flex-col lg:pl-[252px]">
                    <header className="sticky top-0 z-20 flex h-16 shrink-0 items-center justify-between gap-4 border-b border-slate-200/90 bg-white/95 px-4 backdrop-blur-sm sm:px-6 lg:px-8">
                        <div className="flex min-w-0 items-center gap-3">
                            <button
                                type="button"
                                onClick={() => setMobileOpen(true)}
                                className="rounded-lg p-2 text-slate-600 hover:bg-slate-100 lg:hidden"
                                aria-label="Buka menu navigasi"
                            >
                                <Menu className="h-5 w-5" />
                            </button>
                            <div className="min-w-0">
                                <h1 className="truncate text-[17px] font-bold tracking-tight text-slate-900">
                                    {title}
                                </h1>
                                {subtitle && (
                                    <p className="hidden truncate text-[12.5px] text-slate-500 sm:block">
                                        {subtitle}
                                    </p>
                                )}
                            </div>
                        </div>

                        <div className="flex shrink-0 items-center gap-2.5">
                            <span className="hidden rounded-md bg-slate-100 px-2.5 py-1 font-mono text-[11px] font-medium text-slate-600 md:inline-block">
                                WIB · {app.timezone}
                            </span>
                            <Link
                                href={route('notifications.index')}
                                className="relative rounded-lg p-2 text-slate-600 transition-colors hover:bg-slate-100 hover:text-slate-900"
                                title="Notifikasi"
                                aria-label="Notifikasi"
                            >
                                <Bell className="h-4.5 w-4.5" />
                                {unreadCount > 0 && (
                                    <span className="absolute top-1 right-1 flex h-4 min-w-[16px] items-center justify-center rounded-full bg-rose-600 px-1 text-[10px] font-bold text-white tabular-nums">
                                        {unreadCount > 9 ? '9+' : unreadCount}
                                    </span>
                                )}
                            </Link>
                            {user && (
                                <Badge tone={roleBadgeTone(user.role)} className="hidden md:inline-flex">
                                    {user.role_label}
                                </Badge>
                            )}
                            {actions}
                        </div>
                    </header>

                    <main
                        className={cn(
                            'mx-auto w-full max-w-[1360px] flex-1 px-4 py-5 sm:px-6 lg:px-8 lg:py-6',
                            user?.role === 'teknisi_cam_gps' && 'pb-24 lg:pb-6',
                        )}
                    >
                        {(showError || showWarning) && (
                            <div className="mb-5 space-y-2.5">
                                {showError && (
                                    <FlashBanner
                                        type="error"
                                        message={flash.error!}
                                        onDismiss={() => setDismissedFlash(flashKey)}
                                    />
                                )}
                                {showWarning && (
                                    <FlashBanner
                                        type="warning"
                                        message={flash.warning!}
                                        onDismiss={() => setDismissedFlash(flashKey)}
                                    />
                                )}
                            </div>
                        )}
                        {children}
                    </main>

                    <footer
                        className={cn(
                            'border-t border-slate-200/70 px-4 py-3.5 text-center text-[12px] text-slate-400 sm:px-6 lg:px-8',
                            user?.role === 'teknisi_cam_gps' && 'hidden lg:block',
                        )}
                    >
                        HRIS Internal · Data contoh development ditandai <span className="font-medium">[CONTOH]</span> · Zona waktu Asia/Jakarta
                    </footer>

                    {/* Mobile Bottom Navigation Bar — khusus POV Karyawan (mobile-first) */}
                    {user?.role === 'teknisi_cam_gps' && (
                        <nav
                            className="fixed inset-x-0 bottom-0 z-30 border-t border-slate-200 bg-white/95 pb-[env(safe-area-inset-bottom)] shadow-[0_-4px_16px_rgba(15,23,42,0.06)] backdrop-blur-md lg:hidden"
                            aria-label="Navigasi bawah karyawan"
                        >
                            <div className="mx-auto grid max-w-lg grid-cols-5 items-end px-1 pt-1.5 pb-1.5">
                                <Link
                                    href={route('dashboard')}
                                    className={cn(
                                        'flex flex-col items-center gap-0.5 rounded-xl py-1 text-[10.5px] font-medium transition-colors',
                                        currentUrl === '/dashboard'
                                            ? 'text-[#0d9488]'
                                            : 'text-slate-500 hover:text-slate-800',
                                    )}
                                >
                                    <LayoutDashboard className="h-5 w-5" />
                                    <span>Beranda</span>
                                </Link>

                                {hasModule('leaves') ? (
                                    <Link
                                        href={route('leaves.index')}
                                        className={cn(
                                            'flex flex-col items-center gap-0.5 rounded-xl py-1 text-[10.5px] font-medium transition-colors',
                                            currentUrl.startsWith('/cuti')
                                                ? 'text-[#0d9488]'
                                                : 'text-slate-500 hover:text-slate-800',
                                        )}
                                    >
                                        <CalendarDays className="h-5 w-5" />
                                        <span>Cuti</span>
                                    </Link>
                                ) : (
                                    <Link
                                        href={route('rosters.index')}
                                        className={cn(
                                            'flex flex-col items-center gap-0.5 rounded-xl py-1 text-[10.5px] font-medium transition-colors',
                                            currentUrl.startsWith('/absensi/jadwal')
                                                ? 'text-[#0d9488]'
                                                : 'text-slate-500 hover:text-slate-800',
                                        )}
                                    >
                                        <CalendarDays className="h-5 w-5" />
                                        <span>Jadwal</span>
                                    </Link>
                                )}

                                {user.employee_id && hasModule('attendance_self') ? (
                                    <Link
                                        href={route('attendance.clock')}
                                        className="flex flex-col items-center gap-0.5 text-[10.5px] font-semibold text-[#0f2d3e]"
                                    >
                                        <span
                                            className={cn(
                                                '-mt-5 flex h-12 w-12 items-center justify-center rounded-2xl shadow-lg ring-4 ring-white transition active:scale-95',
                                                currentUrl === '/absensi'
                                                    ? 'bg-[#0d9488] text-white'
                                                    : 'bg-[#0f2d3e] text-white',
                                            )}
                                        >
                                            <Camera className="h-5.5 w-5.5" />
                                        </span>
                                        <span>Absen</span>
                                    </Link>
                                ) : (
                                    <Link
                                        href={route('profile.show')}
                                        className="flex flex-col items-center gap-0.5 py-1 text-[10.5px] font-medium text-slate-500"
                                    >
                                        <UserIcon className="h-5 w-5" />
                                        <span>Profil</span>
                                    </Link>
                                )}

                                {user.employee_id && hasModule('payslips') ? (
                                    <Link
                                        href={route('payslips.index')}
                                        className={cn(
                                            'flex flex-col items-center gap-0.5 rounded-xl py-1 text-[10.5px] font-medium transition-colors',
                                            currentUrl.startsWith('/slip-gaji')
                                                ? 'text-[#0d9488]'
                                                : 'text-slate-500 hover:text-slate-800',
                                        )}
                                    >
                                        <FileText className="h-5 w-5" />
                                        <span>Slip Gaji</span>
                                    </Link>
                                ) : (
                                    <Link
                                        href={route('ess.announcements')}
                                        className={cn(
                                            'flex flex-col items-center gap-0.5 rounded-xl py-1 text-[10.5px] font-medium transition-colors',
                                            currentUrl.startsWith('/pengumuman')
                                                ? 'text-[#0d9488]'
                                                : 'text-slate-500 hover:text-slate-800',
                                        )}
                                    >
                                        <Megaphone className="h-5 w-5" />
                                        <span>Info HR</span>
                                    </Link>
                                )}

                                <button
                                    type="button"
                                    onClick={() => setMobileOpen(true)}
                                    className="flex flex-col items-center gap-0.5 rounded-xl py-1 text-[10.5px] font-medium text-slate-500 transition-colors hover:text-slate-800"
                                >
                                    <Menu className="h-5 w-5" />
                                    <span>Menu</span>
                                </button>
                            </div>
                        </nav>
                    )}
                </div>
            </div>
        </>
    );
}
