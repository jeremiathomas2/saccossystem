<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['organization_id', 'name', 'code', 'category', 'interest_rate', 'interest_method', 'min_amount', 'max_amount', 'min_term_months', 'max_term_months', 'repayment_frequency', 'processing_fee_rate', 'insurance_fee_rate', 'penalty_rate', 'requires_guarantor', 'requires_collateral', 'max_loan_multiple', 'status'])]
class LoanProduct extends Model
{
    protected function casts(): array
    {
        return [
            'interest_rate' => 'decimal:4',
            'min_amount' => 'decimal:2',
            'max_amount' => 'decimal:2',
            'processing_fee_rate' => 'decimal:4',
            'insurance_fee_rate' => 'decimal:4',
            'penalty_rate' => 'decimal:4',
            'max_loan_multiple' => 'decimal:2',
            'requires_guarantor' => 'boolean',
            'requires_collateral' => 'boolean',
        ];
    }

    public function loans(): HasMany
    {
        return $this->hasMany(Loan::class);
    }
}
