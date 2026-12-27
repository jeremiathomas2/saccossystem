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

    /**
     * Institution details for display: config defaults overridden by the
     * saved organization record, so profile edits propagate everywhere.
     *
     * @return array{name: string, short_name: string, registration_no: ?string, tin: ?string, email: ?string, phone: ?string, address: ?string, region: ?string, district: ?string}
     */
    public static function profile(): array
    {
        $profile = config('saccos.institution', []);

        $organization = static::current();
        if (! $organization) {
            return $profile;
        }

        foreach (['name', 'short_name', 'registration_no', 'tin', 'email', 'phone', 'address', 'region', 'district'] as $field) {
            if (filled($organization->{$field})) {
                $profile[$field] = $organization->{$field};
            }
        }

        return $profile;
    }
}
