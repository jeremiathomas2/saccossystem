<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['loan_id', 'installment_no', 'due_date', 'principal_due', 'interest_due', 'fee_due', 'penalty_due', 'total_due', 'amount_paid', 'principal_paid', 'interest_paid', 'penalty_paid', 'balance_after', 'status', 'paid_on'])]
class LoanSchedule extends Model
{
    protected function casts(): array
    {
        return [
            'due_date' => 'date',
            'paid_on' => 'date',
            'principal_due' => 'decimal:2',
            'interest_due' => 'decimal:2',
            'fee_due' => 'decimal:2',
            'penalty_due' => 'decimal:2',
            'total_due' => 'decimal:2',
            'amount_paid' => 'decimal:2',
            'principal_paid' => 'decimal:2',
            'interest_paid' => 'decimal:2',
            'penalty_paid' => 'decimal:2',
            'balance_after' => 'decimal:2',
        ];
    }

    public function loan(): BelongsTo
    {
        return $this->belongsTo(Loan::class);
    }
}
