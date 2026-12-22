<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

#[Fillable(['name', 'short_name', 'registration_no', 'tin', 'email', 'phone', 'address', 'region', 'district', 'logo_path', 'currency', 'financial_year_start', 'financial_year_end', 'settings'])]
class Organization extends Model
{
    use SoftDeletes;

    protected function casts(): array
    {
        return [
            'financial_year_start' => 'date',
            'financial_year_end' => 'date',
            'settings' => 'array',
        ];
    }

    public function branches(): HasMany
    {
        return $this->hasMany(Branch::class);
    }

    public function departments(): HasMany
    {
        return $this->hasMany(Department::class);
    }

    public static function current(): ?self
    {
        return static::query()->first();
    }
}
