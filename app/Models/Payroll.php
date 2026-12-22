<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['employee_id', 'period', 'basic', 'allowances', 'gross', 'paye', 'nssf', 'other_deductions', 'net', 'status', 'processed_at'])]
class Payroll extends Model
{
    protected function casts(): array
    {
        return [
            'basic' => 'decimal:2',
            'allowances' => 'decimal:2',
            'gross' => 'decimal:2',
            'paye' => 'decimal:2',
            'nssf' => 'decimal:2',
            'other_deductions' => 'decimal:2',
            'net' => 'decimal:2',
            'processed_at' => 'datetime',
        ];
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }
}
