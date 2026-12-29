<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class EmployeeTaxBpjsProfile extends Model
{
    protected $fillable = [
        'employee_id',
        'ptkp_status',
        'bpjs_kes_active',
        'bpjs_tk_active',
        'bpjs_jkk_rate_percent',
        'bpjs_jp_active',
        'effective_date',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'bpjs_kes_active' => 'boolean',
            'bpjs_tk_active' => 'boolean',
            'bpjs_jkk_rate_percent' => 'string',
            'bpjs_jp_active' => 'boolean',
            'effective_date' => 'date:Y-m-d',
            'is_active' => 'boolean',
        ];
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }
}
