<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['member_id', 'type', 'title', 'file_path', 'status', 'expires_on', 'verified_by', 'verified_at'])]
class MemberDocument extends Model
{
    protected function casts(): array
    {
        return [
            'expires_on' => 'date',
            'verified_at' => 'datetime',
        ];
    }

    public function member(): BelongsTo
    {
        return $this->belongsTo(Member::class);
    }
}
