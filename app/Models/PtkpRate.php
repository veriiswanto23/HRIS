<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PtkpRate extends Model
{
    protected $fillable = ['status', 'ter_category', 'annual_amount_idr', 'effective_date'];

    protected function casts(): array
    {
        return [
            'annual_amount_idr' => 'integer',
            'effective_date' => 'date:Y-m-d',
        ];
    }
}
