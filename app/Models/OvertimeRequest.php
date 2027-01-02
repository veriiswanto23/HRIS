<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class OvertimeRequest extends Model
{
    protected $fillable = [
        'employee_id',
        'work_date',
        'period_month',
        'category',
        'planned_start',
        'planned_end',
        'planned_minutes',
        'actual_minutes',
        'approved_minutes',
        'compensation_type',
        'reason',
        'status',
        'current_step',
        'is_locked',
        'submitted_at',
        'finalized_at',
        'signed_form_path',
        'signed_form_original_name',
        'signed_form_mime',
        'signed_form_size',
        'signed_form_uploaded_by',
        'signed_form_uploaded_at',
    ];

    protected function casts(): array
    {
        return [
            'work_date' => 'date:Y-m-d',
            'planned_start' => 'datetime',
            'planned_end' => 'datetime',
            'planned_minutes' => 'integer',
            'actual_minutes' => 'integer',
            'approved_minutes' => 'integer',
            'is_locked' => 'boolean',
            'submitted_at' => 'datetime',
            'finalized_at' => 'datetime',
            'signed_form_size' => 'integer',
            'signed_form_uploaded_at' => 'datetime',
        ];
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    public function signedFormUploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'signed_form_uploaded_by');
    }

    public function approvalLogs(): HasMany
    {
        return $this->hasMany(ApprovalLog::class, 'approvable_id')
            ->where('approvable_type', 'OvertimeRequest')
            ->orderBy('created_at')
            ->orderBy('id');
    }
}
