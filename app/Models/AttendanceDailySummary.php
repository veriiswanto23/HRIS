<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AttendanceDailySummary extends Model
{
    protected $fillable = [
        'employee_id',
        'work_date',
        'site_id',
        'roster_id',
        'clock_in_at',
        'clock_out_at',
        'status',
        'late_minutes',
        'worked_minutes',
        'is_corrected',
        'needs_review',
    ];

    protected function casts(): array
    {
        return [
            'work_date' => 'date:Y-m-d',
            'clock_in_at' => 'datetime',
            'clock_out_at' => 'datetime',
            'late_minutes' => 'integer',
            'worked_minutes' => 'integer',
            'is_corrected' => 'boolean',
            'needs_review' => 'boolean',
        ];
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    public function site(): BelongsTo
    {
        return $this->belongsTo(Site::class);
    }

    public function roster(): BelongsTo
    {
        return $this->belongsTo(Roster::class);
    }
}
