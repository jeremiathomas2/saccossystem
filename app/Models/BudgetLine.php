<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['budget_id', 'cost_centre', 'account_id', 'allocated_amount', 'actual_amount', 'period', 'notes'])]
class BudgetLine extends Model
{
    protected function casts(): array
    {
        return [
            'allocated_amount' => 'decimal:2',
            'actual_amount' => 'decimal:2',
        ];
    }

    public function budget(): BelongsTo
    {
        return $this->belongsTo(Budget::class);
    }

    public function account(): BelongsTo
    {
        return $this->belongsTo(Account::class);
    }
}
