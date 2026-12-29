<?php

namespace App\Enums;

enum AppModule: string
{
    case DASHBOARD = 'dashboard';
    case EMPLOYEES = 'employees';
    case ATTENDANCE_SELF = 'attendance_self';
    case ATTENDANCE_MONITORING = 'attendance_monitoring';
    case ROSTERS = 'rosters';
    case SHIFTS = 'shifts';
    case CORRECTIONS = 'corrections';
    case SHIFT_SWAPS = 'shift_swaps';
    case ATTENDANCE_RECAP = 'attendance_recap';
    case LEAVES = 'leaves';
    case LEAVE_CALENDAR = 'leave_calendar';
    case OVERTIMES = 'overtimes';
    case HOLIDAYS = 'holidays';
    case LEAVE_TYPES = 'leave_types';
    case PAYROLL = 'payroll';
    case REPORTS = 'reports';
    case IMPORTS = 'imports';
    case PAYSLIPS = 'payslips';
    case ESS_PROFILE = 'ess_profile';
    case ESS_ANNOUNCEMENTS = 'ess_announcements';
    case ORGANIZATION = 'organization';
    case AUDIT_LOGS = 'audit_logs';
    case SETTINGS = 'settings';
    case TWO_FACTOR = 'two_factor';

    public function label(): string
    {
        return match ($this) {
            self::DASHBOARD => 'Dashboard',
            self::EMPLOYEES => 'Data Karyawan',
            self::ATTENDANCE_SELF => 'Absensi Mandiri',
            self::ATTENDANCE_MONITORING => 'Monitoring Kehadiran',
            self::ROSTERS => 'Jadwal / Roster',
            self::SHIFTS => 'Master Shift',
            self::CORRECTIONS => 'Koreksi Absensi',
            self::SHIFT_SWAPS => 'Tukar Shift',
            self::ATTENDANCE_RECAP => 'Rekap & Ekspor Absensi',
            self::LEAVES => 'Cuti, Izin & Sakit',
            self::LEAVE_CALENDAR => 'Kalender Tim',
            self::OVERTIMES => 'Lembur',
            self::HOLIDAYS => 'Hari Libur',
            self::LEAVE_TYPES => 'Jenis Cuti & Izin',
            self::PAYROLL => 'Payroll & Penggajian',
            self::REPORTS => 'Laporan & Analitik',
            self::IMPORTS => 'Impor Excel Karyawan',
            self::PAYSLIPS => 'Slip Gaji Saya',
            self::ESS_PROFILE => 'Koreksi Data Pribadi',
            self::ESS_ANNOUNCEMENTS => 'Pengumuman & Dokumen',
            self::ORGANIZATION => 'Master Organisasi',
            self::AUDIT_LOGS => 'Audit Log',
            self::SETTINGS => 'Pengaturan Gaji & Wilayah',
            self::TWO_FACTOR => 'Keamanan 2FA',
        };
    }

    public function group(): string
    {
        return match ($this) {
            self::DASHBOARD, self::EMPLOYEES => 'Utama',
            self::ATTENDANCE_SELF,
            self::ATTENDANCE_MONITORING,
            self::ROSTERS,
            self::SHIFTS,
            self::CORRECTIONS,
            self::SHIFT_SWAPS,
            self::ATTENDANCE_RECAP => 'Absensi & Shift',
            self::LEAVES,
            self::LEAVE_CALENDAR,
            self::OVERTIMES,
            self::HOLIDAYS,
            self::LEAVE_TYPES => 'Cuti & Lembur',
            self::PAYROLL, self::REPORTS, self::IMPORTS => 'Payroll & Keuangan',
            self::PAYSLIPS, self::ESS_PROFILE, self::ESS_ANNOUNCEMENTS => 'Layanan Mandiri',
            self::ORGANIZATION => 'Master Organisasi',
            self::AUDIT_LOGS, self::SETTINGS, self::TWO_FACTOR => 'Pengaturan & Audit',
        };
    }

    /**
     * @return array<string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }

    /**
     * @return array<int, array{value: string, label: string, group: string}>
     */
    public static function options(): array
    {
        return array_map(
            fn (self $m) => [
                'value' => $m->value,
                'label' => $m->label(),
                'group' => $m->group(),
            ],
            self::cases(),
        );
    }

    /**
     * Hak akses modul default setiap role (identik dengan aturan bawaan Tahap 1–5).
     *
     * @return array<string>
     */
    public static function defaultsForRole(UserRole $role): array
    {
        return match ($role) {
            UserRole::SUPER_ADMIN => self::values(),
            UserRole::HR => [
                self::DASHBOARD->value,
                self::EMPLOYEES->value,
                self::ATTENDANCE_SELF->value,
                self::ATTENDANCE_MONITORING->value,
                self::ROSTERS->value,
                self::SHIFTS->value,
                self::CORRECTIONS->value,
                self::SHIFT_SWAPS->value,
                self::ATTENDANCE_RECAP->value,
                self::LEAVES->value,
                self::LEAVE_CALENDAR->value,
                self::OVERTIMES->value,
                self::HOLIDAYS->value,
                self::LEAVE_TYPES->value,
                self::PAYROLL->value,
                self::REPORTS->value,
                self::IMPORTS->value,
                self::PAYSLIPS->value,
                self::ESS_PROFILE->value,
                self::ESS_ANNOUNCEMENTS->value,
                self::ORGANIZATION->value,
                self::AUDIT_LOGS->value,
                self::SETTINGS->value,
                self::TWO_FACTOR->value,
            ],
            UserRole::FINANCE => [
                self::DASHBOARD->value,
                self::EMPLOYEES->value,
                self::ATTENDANCE_SELF->value,
                self::ATTENDANCE_MONITORING->value,
                self::ROSTERS->value,
                self::SHIFTS->value,
                self::CORRECTIONS->value,
                self::SHIFT_SWAPS->value,
                self::ATTENDANCE_RECAP->value,
                self::LEAVES->value,
                self::LEAVE_CALENDAR->value,
                self::OVERTIMES->value,
                self::HOLIDAYS->value,
                self::LEAVE_TYPES->value,
                self::PAYROLL->value,
                self::REPORTS->value,
                self::PAYSLIPS->value,
                self::ESS_PROFILE->value,
                self::ESS_ANNOUNCEMENTS->value,
                self::ORGANIZATION->value,
                self::SETTINGS->value,
                self::TWO_FACTOR->value,
            ],
            UserRole::CONTROL_ROOM => [
                self::DASHBOARD->value,
                self::EMPLOYEES->value,
                self::ATTENDANCE_SELF->value,
                self::ATTENDANCE_MONITORING->value,
                self::ROSTERS->value,
                self::SHIFTS->value,
                self::CORRECTIONS->value,
                self::SHIFT_SWAPS->value,
                self::ATTENDANCE_RECAP->value,
                self::LEAVES->value,
                self::LEAVE_CALENDAR->value,
                self::OVERTIMES->value,
                self::HOLIDAYS->value,
                self::LEAVE_TYPES->value,
                self::REPORTS->value,
                self::PAYSLIPS->value,
                self::ESS_PROFILE->value,
                self::ESS_ANNOUNCEMENTS->value,
                self::ORGANIZATION->value,
            ],
            UserRole::COMMAND_CENTER => [
                self::DASHBOARD->value,
                self::EMPLOYEES->value,
                self::ATTENDANCE_SELF->value,
                self::ATTENDANCE_MONITORING->value,
                self::ROSTERS->value,
                self::SHIFTS->value,
                self::CORRECTIONS->value,
                self::SHIFT_SWAPS->value,
                self::ATTENDANCE_RECAP->value,
                self::LEAVES->value,
                self::LEAVE_CALENDAR->value,
                self::OVERTIMES->value,
                self::HOLIDAYS->value,
                self::LEAVE_TYPES->value,
                self::REPORTS->value,
                self::PAYSLIPS->value,
                self::ESS_PROFILE->value,
                self::ESS_ANNOUNCEMENTS->value,
                self::ORGANIZATION->value,
                self::TWO_FACTOR->value,
            ],
            UserRole::TEKNISI_CAM_GPS => [
                self::DASHBOARD->value,
                self::ATTENDANCE_SELF->value,
                self::ROSTERS->value,
                self::CORRECTIONS->value,
                self::SHIFT_SWAPS->value,
                self::LEAVES->value,
                self::LEAVE_CALENDAR->value,
                self::OVERTIMES->value,
                self::HOLIDAYS->value,
                self::PAYSLIPS->value,
                self::ESS_PROFILE->value,
                self::ESS_ANNOUNCEMENTS->value,
            ],
        };
    }
}
