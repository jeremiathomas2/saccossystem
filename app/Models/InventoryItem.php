<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['organization_id', 'sku', 'name', 'category', 'unit', 'quantity', 'reorder_level', 'unit_cost', 'location', 'status'])]
class InventoryItem extends Model
{
    protected function casts(): array
    {
        return ['unit_cost' => 'decimal:2'];
    }

    public function movements(): HasMany
    {
        return $this->hasMany(StockMovement::class);
    }

    public function isLowStock(): bool
    {
        return $this->quantity <= $this->reorder_level;
    }

    public function stockValue(): float
    {
        return (float) $this->quantity * (float) $this->unit_cost;
    }
}
