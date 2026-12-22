<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['meeting_id', 'resolution_no', 'title', 'description', 'status', 'decided_on', 'owner'])]
class Resolution extends Model
{
    protected function casts(): array
    {
        return ['decided_on' => 'date'];
    }

    public function meeting(): BelongsTo
    {
        return $this->belongsTo(Meeting::class);
    }
}
