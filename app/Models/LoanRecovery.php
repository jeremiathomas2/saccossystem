<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['loan_id', 'action_type', 'description', 'action_date', 'amount_recovered', 'officer_id', 'status', 'follow_up_on'])]
class LoanRecovery extends Model
{
    protected function casts(): array
    {
        return [
            'amount_recovered' => 'decimal:2',
            'action_date' => 'date',
            'follow_up_on' => 'date',
        ];
    }

    public function loan(): BelongsTo
    {
        return $this->belongsTo(Loan::class);
    }
}
