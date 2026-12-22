<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['organization_id', 'ref_no', 'title', 'category', 'description', 'likelihood', 'impact', 'score', 'rating', 'owner', 'mitigation_plan', 'status', 'review_date'])]
class Risk extends Model
{
    protected function casts(): array
    {
        return ['review_date' => 'date'];
    }

    public function scopeHigh($query)
    {
        return $query->whereIn('rating', ['High', 'Critical']);
    }
}
