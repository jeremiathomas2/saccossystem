<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Support\Str;

#[Fillable(['tokenable_type', 'tokenable_id', 'name', 'token_hash', 'abilities', 'last_used_at', 'expires_at'])]
class ApiToken extends Model
{
    protected function casts(): array
    {
        return [
            'abilities' => 'array',
            'last_used_at' => 'datetime',
            'expires_at' => 'datetime',
        ];
    }

    public function tokenable(): MorphTo
    {
        return $this->morphTo();
    }

    public static function issue(Model $tokenable, string $name = 'mobile', array $abilities = ['*'], ?int $ttlDays = null): string
    {
        $plain = Str::random(64);

        static::create([
            'tokenable_type' => $tokenable->getMorphClass(),
            'tokenable_id' => $tokenable->getKey(),
            'name' => $name,
            'token_hash' => hash('sha256', $plain),
            'abilities' => $abilities,
            'expires_at' => $ttlDays ? now()->addDays($ttlDays) : null,
        ]);

        return $plain;
    }

    public static function findByPlain(string $plain): ?self
    {
        return static::query()
            ->where('token_hash', hash('sha256', $plain))
            ->first();
    }

    public function isValid(): bool
    {
        return $this->expires_at === null || $this->expires_at->isFuture();
    }
}
