<?php

namespace App\Enums;

enum PlacementChangeType: string
{
    case AWAL = 'awal';
    case MUTASI = 'mutasi';
    case PROMOSI = 'promosi';
    case DEMOSI = 'demosi';
    case ROTASI = 'rotasi';

    public function label(): string
    {
        return match ($this) {
            self::AWAL => 'Penempatan Awal',
            self::MUTASI => 'Mutasi',
            self::PROMOSI => 'Promosi',
            self::DEMOSI => 'Demosi',
            self::ROTASI => 'Rotasi',
        };
    }

    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }

    public static function options(): array
    {
        return array_map(
            fn (self $type) => ['value' => $type->value, 'label' => $type->label()],
            self::cases(),
        );
    }
}
