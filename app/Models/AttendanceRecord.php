<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class AttendanceRecord extends Model
{
    protected $fillable = [
        'employee_id',
        'placement_id',
        'site_id',
        'roster_id',
        'work_date',
        'type',
        'client_uuid',
        'client_recorded_at',
        'server_received_at',
        'recorded_offline',
        'latitude',
        'longitude',
        'accuracy_meters',
        'distance_meters',
        'geofence_radius_meters',
        'is_within_radius',
        'status',
        'late_minutes',
        'fake_gps_suspected',
        'fake_gps_reasons',
        'review_status',
        'reviewed_by',
        'reviewed_at',
        'review_notes',
        'selfie_path',
        'selfie_mime',
        'device_info',
    ];

    protected $hidden = [
        'selfie_path',
    ];

    protected function casts(): array
    {
        return [
            'work_date' => 'date:Y-m-d',
            'client_recorded_at' => 'datetime',
            'server_received_at' => 'datetime',
            'recorded_offline' => 'boolean',
            'latitude' => 'decimal:7',
            'longitude' => 'decimal:7',
            'accuracy_meters' => 'decimal:2',
            'distance_meters' => 'integer',
            'geofence_radius_meters' => 'integer',
            'is_within_radius' => 'boolean',
            'late_minutes' => 'integer',
            'fake_gps_suspected' => 'boolean',
            'fake_gps_reasons' => 'array',
            'reviewed_at' => 'datetime',
        ];
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    public function placement(): BelongsTo
    {
        return $this->belongsTo(EmployeePlacement::class, 'placement_id');
    }

    public function site(): BelongsTo
    {
        return $this->belongsTo(Site::class);
    }

    public function roster(): BelongsTo
    {
        return $this->belongsTo(Roster::class);
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    public function corrections(): HasMany
    {
        return $this->hasMany(AttendanceCorrection::class);
    }
}
