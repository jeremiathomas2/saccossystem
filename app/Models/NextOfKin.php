<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['member_id', 'name', 'relationship', 'phone', 'address'])]
class NextOfKin extends Model
{
    protected $table = 'next_of_kins';

    public function member(): BelongsTo
    {
        return $this->belongsTo(Member::class);
    }
}
