<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['organization_id', 'name', 'code', 'share_value', 'min_shares', 'max_shares', 'dividend_rate', 'status'])]
class ShareProduct extends Model
{
    protected function casts(): array
    {
        return [
            'share_value' => 'decimal:2',
            'dividend_rate' => 'decimal:4',
        ];
    }

    public function accounts(): HasMany
    {
        return $this->hasMany(ShareAccount::class);
    }
}
