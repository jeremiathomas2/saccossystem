<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['loan_id', 'member_id', 'guarantor_name', 'phone', 'national_id', 'relationship', 'guaranteed_amount', 'status', 'consent_at'])]
class LoanGuarantor extends Model
{
    protected function casts(): array
    {
        return [
            'guaranteed_amount' => 'decimal:2',
            'consent_at' => 'datetime',
        ];
    }

    public function loan(): BelongsTo
    {
        return $this->belongsTo(Loan::class);
    }

    public function member(): BelongsTo
    {
        return $this->belongsTo(Member::class);
    }
}
