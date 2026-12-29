<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PayrollParameter extends Model
{
    protected $fillable = ['key', 'value', 'value_type', 'effective_date', 'source', 'description'];

    protected function casts(): array
    {
        return ['effective_date' => 'date:Y-m-d'];
    }

    public static function getValueOn(string $key, string $asOfDate, ?string $default = null): ?string
    {
        $row = static::where('key', $key)
            ->where('effective_date', '<=', $asOfDate)
            ->orderByDesc('effective_date')
            ->first();

        return $row?->value ?? $default;
    }
}
