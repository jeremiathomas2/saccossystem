<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

#[Fillable(['organization_id', 'branch_id', 'category', 'title', 'owner_type', 'owner_id', 'file_path', 'original_name', 'mime', 'size', 'version', 'expiry_on', 'status', 'uploaded_by', 'verified_by', 'verified_at'])]
class Document extends Model
{
    protected function casts(): array
    {
        return [
            'expiry_on' => 'date',
            'verified_at' => 'datetime',
        ];
    }

    public function owner(): MorphTo
    {
        return $this->morphTo();
    }

    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }
}
