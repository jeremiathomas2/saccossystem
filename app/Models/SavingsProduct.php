<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['organization_id', 'name', 'code', 'type', 'interest_rate', 'interest_method', 'min_balance', 'min_deposit', 'withdrawal_notice_days', 'status'])]
class SavingsProduct extends Model
{
    protected function casts(): array
    {
        return [
            'interest_rate' => 'decimal:4',
            'min_balance' => 'decimal:2',
            'min_deposit' => 'decimal:2',
        ];
    }

    public function accounts(): HasMany
    {
        return $this->hasMany(SavingsAccount::class);
    }
}
