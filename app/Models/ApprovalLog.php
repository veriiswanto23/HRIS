<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

class ApprovalLog extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'approvable_type',
        'approvable_id',
        'step',
        'decision',
        'approver_id',
        'notes',
        'created_at',
    ];

    protected function casts(): array
    {
        return [
            'created_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Approval log bersifat append-only.'));
        static::deleting(fn () => throw new LogicException('Approval log bersifat append-only.'));
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approver_id');
    }
}
