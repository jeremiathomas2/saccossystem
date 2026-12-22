<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['shift_no', 'user_id', 'branch_id', 'opening_balance', 'deposits_total', 'withdrawals_total', 'repayments_total', 'disbursements_total', 'expected_cash', 'counted_cash', 'variance', 'status', 'opened_at', 'closed_at', 'closed_by', 'notes'])]
class CashierShift extends Model
{
    protected function casts(): array
    {
        return [
            'opening_balance' => 'decimal:2',
            'deposits_total' => 'decimal:2',
            'withdrawals_total' => 'decimal:2',
            'repayments_total' => 'decimal:2',
            'disbursements_total' => 'decimal:2',
            'expected_cash' => 'decimal:2',
            'counted_cash' => 'decimal:2',
            'variance' => 'decimal:2',
            'opened_at' => 'datetime',
            'closed_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function transactions(): HasMany
    {
        return $this->hasMany(CashTransaction::class);
    }
}
