<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['committee_id', 'member_name', 'role', 'appointed_on', 'status'])]
class CommitteeMember extends Model
{
    protected function casts(): array
    {
        return ['appointed_on' => 'date'];
    }

    public function committee(): BelongsTo
    {
        return $this->belongsTo(Committee::class);
    }
}
