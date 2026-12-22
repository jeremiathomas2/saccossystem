<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['fixed_asset_id', 'period', 'amount', 'accumulated', 'posted_on'])]
class AssetDepreciation extends Model
{
    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'accumulated' => 'decimal:2',
            'posted_on' => 'date',
        ];
    }

    public function asset(): BelongsTo
    {
        return $this->belongsTo(FixedAsset::class, 'fixed_asset_id');
    }
}
