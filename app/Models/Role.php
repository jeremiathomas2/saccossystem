<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['name', 'slug', 'description', 'dashboard', 'is_system', 'approval_limit'])]
class Role extends Model
{
    protected function casts(): array
    {
        return [
            'is_system' => 'boolean',
            'approval_limit' => 'decimal:2',
        ];
    }

    public function permissions(): BelongsToMany
    {
        return $this->belongsToMany(Permission::class);
    }

    public function users(): BelongsToMany
    {
        return $this->belongsToMany(User::class);
    }

    public function hasPermission(string $slug): bool
    {
        return $this->permissions->contains('slug', $slug);
    }

    /**
     * Grant a set of permission slugs (creating missing permissions on the fly).
     */
    public function syncPermissions(array $slugs): void
    {
        $ids = Permission::query()->whereIn('slug', $slugs)->pluck('id');
        $this->permissions()->sync($ids);
    }
}
