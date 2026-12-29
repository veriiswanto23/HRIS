<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RegionalAllowance extends Model
{
    protected $fillable = ['region_id', 'site_id', 'amount_idr', 'effective_date', 'is_active', 'notes'];

    protected function casts(): array
    {
        return [
            'amount_idr' => 'integer',
            'effective_date' => 'date:Y-m-d',
            'is_active' => 'boolean',
        ];
    }

    public function region(): BelongsTo
    {
        return $this->belongsTo(Region::class);
    }

    public function site(): BelongsTo
    {
        return $this->belongsTo(Site::class);
    }
}
