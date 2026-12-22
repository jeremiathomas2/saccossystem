<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['organization_id', 'ref_no', 'title', 'area', 'description', 'risk_rating', 'owner', 'due_on', 'recommendation', 'status', 'closed_at'])]
class AuditFinding extends Model
{
    protected function casts(): array
    {
        return [
            'due_on' => 'date',
            'closed_at' => 'datetime',
        ];
    }
}
