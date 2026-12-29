<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use LogicException;

class PayrollPeriod extends Model
{
    protected $fillable = [
        'period_month',
        'start_date',
        'end_date',
        'pay_date',
        'status',
        'include_thr',
        'total_gross_idr',
        'total_deduction_idr',
        'total_net_pay_idr',
        'total_company_cost_idr',
        'calculated_by',
        'calculated_at',
        'approved_by',
        'approved_at',
        'locked_by',
        'locked_at',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'start_date' => 'date:Y-m-d',
            'end_date' => 'date:Y-m-d',
            'pay_date' => 'date:Y-m-d',
            'include_thr' => 'boolean',
            'total_gross_idr' => 'integer',
            'total_deduction_idr' => 'integer',
            'total_net_pay_idr' => 'integer',
            'total_company_cost_idr' => 'integer',
            'calculated_at' => 'datetime',
            'approved_at' => 'datetime',
            'locked_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        // Setelah terkunci, tidak boleh diubah siapa pun termasuk admin!
        static::updating(function (self $period): void {
            if ($period->getOriginal('status') === 'terkunci') {
                throw new LogicException('Periode payroll sudah terkunci dan tidak dapat diubah siapa pun. Gunakan transaksi penyesuaian.');
            }
        });

        static::deleting(function (self $period): void {
            if ($period->getOriginal('status') === 'terkunci') {
                throw new LogicException('Periode payroll terkunci tidak dapat dihapus.');
            }
        });
    }

    public function items(): HasMany
    {
        return $this->hasMany(PayrollItem::class);
    }

    public function locker(): BelongsTo
    {
        return $this->belongsTo(User::class, 'locked_by');
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }
}
