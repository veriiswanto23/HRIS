<?php

namespace App\Enums;

enum UserRole: string
{
    case SUPER_ADMIN = 'super_admin';
    case HR = 'hr';
    case FINANCE = 'finance';
    case TEKNISI_CAM_GPS = 'teknisi_cam_gps';
    case CONTROL_ROOM = 'control_room';
    case COMMAND_CENTER = 'command_center';

    public function label(): string
    {
        return match ($this) {
            self::SUPER_ADMIN => 'Super Admin',
            self::HR => 'HR',
            self::FINANCE => 'Finance',
            self::TEKNISI_CAM_GPS => 'Teknisi Cam / GPS',
            self::CONTROL_ROOM => 'Control Room',
            self::COMMAND_CENTER => 'Command Center',
        };
    }

    /**
     * Role lapangan mandiri (mobile-first, hanya akses data & absensi milik sendiri).
     */
    public function isFieldEmployee(): bool
    {
        return $this === self::TEKNISI_CAM_GPS;
    }

    /**
     * Role pengawas / operasional (cakupan dibatasi oleh region/site scope bila diatur).
     */
    public function isScopedSupervisor(): bool
    {
        return in_array($this, [self::CONTROL_ROOM, self::COMMAND_CENTER], true);
    }

    /**
     * Hanya Super Admin & HR yang boleh melihat data sensitif mentah
     * (NIK KTP, NPWP, BPJS, rekening bank).
     */
    public function canViewSensitiveData(): bool
    {
        return in_array($this, [self::SUPER_ADMIN, self::HR], true);
    }

    public function canManageOrganization(): bool
    {
        return in_array($this, [self::SUPER_ADMIN, self::HR], true);
    }

    public function canManageEmployees(): bool
    {
        return in_array($this, [self::SUPER_ADMIN, self::HR], true);
    }

    public function canViewAuditLogs(): bool
    {
        return in_array($this, [self::SUPER_ADMIN, self::HR], true);
    }

    public function canManageUsers(): bool
    {
        return $this === self::SUPER_ADMIN;
    }

    public function hasGlobalVisibility(): bool
    {
        return in_array($this, [self::SUPER_ADMIN, self::HR, self::FINANCE], true);
    }

    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }

    public static function options(): array
    {
        return array_map(
            fn (self $role) => ['value' => $role->value, 'label' => $role->label()],
            self::cases(),
        );
    }
}
