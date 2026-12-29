<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class SalaryComponent extends Model
{
    use SoftDeletes;

    protected $fillable = ['code', 'name', 'category', 'is_taxable', 'is_bpjs_base', 'is_prorated', 'is_active'];

    protected function casts(): array
    {
        return [
            'is_taxable' => 'boolean',
            'is_bpjs_base' => 'boolean',
            'is_prorated' => 'boolean',
            'is_active' => 'boolean',
        ];
    }
}
