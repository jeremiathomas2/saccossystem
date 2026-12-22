<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['organization_id', 'ref_no', 'title', 'area', 'description', 'severity', 'regulatory_body', 'owner', 'corrective_action', 'due_on', 'status', 'resolved_at'])]
class ComplianceFinding extends Model
{
    protected function casts(): array
    {
        return [
            'due_on' => 'date',
            'resolved_at' => 'datetime',
        ];
    }
}
