<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['bank_account_id', 'statement_date', 'statement_balance', 'book_balance', 'difference', 'status', 'reconciled_by', 'reconciled_at'])]
class BankReconciliation extends Model
{
    protected function casts(): array
    {
        return [
            'statement_date' => 'date',
            'reconciled_at' => 'datetime',
            'statement_balance' => 'decimal:2',
            'book_balance' => 'decimal:2',
            'difference' => 'decimal:2',
        ];
    }

    public function bankAccount(): BelongsTo
    {
        return $this->belongsTo(BankAccount::class);
    }
}
