<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ProfileChangeRequest extends Model
{
    protected $fillable = ['employee_id', 'requested_changes', 'old_values', 'reason', 'status', 'reviewed_by', 'reviewed_at', 'review_notes'];

    protected function casts(): array
    {
        return [
            'requested_changes' => 'array',
            'old_values' => 'array',
            'reviewed_at' => 'datetime',
        ];
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }
}
