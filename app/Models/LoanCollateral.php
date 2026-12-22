<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['loan_id', 'type', 'description', 'owner_name', 'estimated_value', 'verified_value', 'valuation_date', 'document_no', 'status'])]
class LoanCollateral extends Model
{
    protected function casts(): array
    {
        return [
            'estimated_value' => 'decimal:2',
            'verified_value' => 'decimal:2',
            'valuation_date' => 'date',
        ];
    }

    public function loan(): BelongsTo
    {
        return $this->belongsTo(Loan::class);
    }
}
