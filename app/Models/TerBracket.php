<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class TerBracket extends Model
{
    protected $fillable = ['category', 'min_gross_idr', 'max_gross_idr', 'rate_percent', 'effective_date'];

    protected function casts(): array
    {
        return [
            'min_gross_idr' => 'integer',
            'max_gross_idr' => 'integer',
            'rate_percent' => 'string',
            'effective_date' => 'date:Y-m-d',
        ];
    }
}
