<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['member_id', 'share_product_id', 'account_no', 'shares', 'balance', 'status', 'opened_on'])]
class ShareAccount extends Model
{
    protected function casts(): array
    {
        return [
            'balance' => 'decimal:2',
            'opened_on' => 'date',
        ];
    }

    public function member(): BelongsTo
    {
        return $this->belongsTo(Member::class);
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(ShareProduct::class, 'share_product_id');
    }

    public function transactions(): HasMany
    {
        return $this->hasMany(ShareTransaction::class);
    }
}
