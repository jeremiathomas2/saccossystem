<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

#[Fillable(['workflow', 'transaction_ref', 'subject_type', 'subject_id', 'amount', 'current_step', 'approver_id', 'status', 'notes', 'decided_at'])]
class ApprovalRequest extends Model
{
    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'decided_at' => 'datetime',
        ];
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approver_id');
    }

    public function subject(): MorphTo
    {
        return $this->morphTo();
    }
}
