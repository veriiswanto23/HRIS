<?php

namespace App\Enums;

enum ContractType: string
{
    case PKWT = 'PKWT';
    case PKWTT = 'PKWTT';

    public function label(): string
    {
        return match ($this) {
            self::PKWT => 'PKWT (Kontrak)',
            self::PKWTT => 'PKWTT (Tetap)',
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
