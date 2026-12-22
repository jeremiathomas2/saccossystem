<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['ref_no', 'member_id', 'type', 'description', 'amount', 'channel', 'severity', 'status', 'reported_to', 'raised_at'])]
class SuspiciousActivity extends Model
{
    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'raised_at' => 'datetime',
        ];
    }

    public function member(): BelongsTo
    {
        return $this->belongsTo(Member::class);
    }
}
