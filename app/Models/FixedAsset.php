<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['organization_id', 'branch_id', 'asset_code', 'name', 'category', 'description', 'location', 'custodian_id', 'acquisition_date', 'acquisition_cost', 'residual_value', 'useful_life_years', 'accumulated_depreciation', 'net_book_value', 'depreciation_method', 'status', 'disposed_on', 'disposal_value'])]
class FixedAsset extends Model
{
    protected function casts(): array
    {
        return [
            'acquisition_date' => 'date',
            'disposed_on' => 'date',
            'acquisition_cost' => 'decimal:2',
            'residual_value' => 'decimal:2',
            'accumulated_depreciation' => 'decimal:2',
            'net_book_value' => 'decimal:2',
            'disposal_value' => 'decimal:2',
        ];
    }

    public function custodian(): BelongsTo
    {
        return $this->belongsTo(User::class, 'custodian_id');
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function depreciations(): HasMany
    {
        return $this->hasMany(AssetDepreciation::class);
    }

    public function annualDepreciation(): float
    {
        $depreciable = (float) $this->acquisition_cost - (float) $this->residual_value;

        return $this->useful_life_years > 0 ? round($depreciable / $this->useful_life_years, 2) : 0.0;
    }
}
