declare global {
    function route(name?: string, params?: Record<string, unknown> | string | number, absolute?: boolean): string;
}

export function formatDateId(value: string | null | undefined): string {
    if (!value) return '—';
    const parts = value.slice(0, 10).split('-');
    if (parts.length !== 3) return value;

    const [year, month, day] = parts;
    const months = ['Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];
    const mIdx = Number(month) - 1;
    if (mIdx < 0 || mIdx > 11) return value;

    return `${Number(day)} ${months[mIdx]} ${year}`;
}

export function employeeStatusTone(status: string): 'success' | 'neutral' | 'danger' | 'warning' {
    switch (status) {
        case 'aktif':
            return 'success';
        case 'habis_kontrak':
            return 'warning';
        case 'resign':
            return 'danger';
        default:
            return 'neutral';
    }
}

export function roleBadgeTone(role: string): 'brand' | 'info' | 'warning' | 'success' | 'neutral' {
    switch (role) {
        case 'super_admin':
            return 'brand';
        case 'hr':
            return 'success';
        case 'finance':
            return 'info';
        case 'command_center':
            return 'warning';
        case 'control_room':
            return 'warning';
        case 'teknisi_cam_gps':
        default:
            return 'neutral';
    }
}

export function formatRupiah(value: number | string | null | undefined): string {
    const num = Number(value ?? 0);
    if (!Number.isFinite(num)) return 'Rp\u00A00';
    return 'Rp\u00A0' + Math.round(num).toLocaleString('id-ID');
}

export function formatPeriodId(periodMonth: string | null | undefined): string {
    if (!periodMonth) return '—';
    const [year, month] = periodMonth.split('-');
    const months = ['Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];
    const idx = Number(month) - 1;
    if (!year || idx < 0 || idx > 11) return periodMonth;
    return `${months[idx]} ${year}`;
}

export function cn(...classes: Array<string | false | null | undefined>): string {
    return classes.filter(Boolean).join(' ');
}

export {};
