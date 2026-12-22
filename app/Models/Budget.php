<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['organization_id', 'name', 'financial_year', 'total_amount', 'status', 'notes'])]
class Budget extends Model
{
    protected function casts(): array
    {
        return ['total_amount' => 'decimal:2'];
    }

    public function lines(): HasMany
    {
        return $this->hasMany(BudgetLine::class);
    }

    public function utilizedPercent(): float
    {
        $allocated = (float) $this->lines()->sum('allocated_amount');
        $actual = (float) $this->lines()->sum('actual_amount');

        return $allocated > 0 ? round($actual / $allocated * 100, 1) : 0.0;
    }
}
