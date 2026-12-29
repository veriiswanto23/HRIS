<?php

namespace App\Enums;

enum EmployeeStatus: string
{
    case AKTIF = 'aktif';
    case NONAKTIF = 'nonaktif';
    case RESIGN = 'resign';
    case HABIS_KONTRAK = 'habis_kontrak';

    public function label(): string
    {
        return match ($this) {
            self::AKTIF => 'Aktif',
            self::NONAKTIF => 'Nonaktif',
            self::RESIGN => 'Resign',
            self::HABIS_KONTRAK => 'Habis Kontrak',
        };
    }

    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }

    public static function options(): array
    {
        return array_map(
            fn (self $status) => ['value' => $status->value, 'label' => $status->label()],
            self::cases(),
        );
    }
}
