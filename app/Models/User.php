<?php

namespace App\Models;

use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

#[Fillable(['name', 'email', 'username', 'password', 'phone', 'employee_no', 'branch_id', 'department_id', 'job_title', 'status', 'is_active', 'avatar_path', 'last_login_at', 'last_login_ip', 'failed_login_attempts', 'locked_until', 'two_factor_enabled', 'two_factor_secret', 'password_changed_at', 'must_change_password', 'notes'])]
#[Hidden(['password', 'remember_token', 'two_factor_secret'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'is_active' => 'boolean',
            'two_factor_enabled' => 'boolean',
            'must_change_password' => 'boolean',
            'last_login_at' => 'datetime',
            'locked_until' => 'datetime',
            'password_changed_at' => 'datetime',
        ];
    }

    public function roles(): BelongsToMany
    {
        return $this->belongsToMany(Role::class);
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    public function loginHistories(): HasMany
    {
        return $this->hasMany(LoginHistory::class);
    }

    public function notifications(): HasMany
    {
        return $this->hasMany(Notification::class);
    }

    /**
     * Flattened permission slugs across every assigned role.
     */
    public function permissionSlugs(): array
    {
        return $this->roles->loadMissing('permissions')
            ->flatMap(fn (Role $role) => $role->permissions->pluck('slug'))
            ->unique()
            ->values()
            ->all();
    }

    /** @var array<string, bool> */
    protected array $permissionCache = [];

    public function hasPermission(string $slug): bool
    {
        $key = $this->getKey().':'.$slug;
        if (array_key_exists($key, $this->permissionCache)) {
            return $this->permissionCache[$key];
        }

        return $this->permissionCache[$key] = in_array($slug, $this->permissionSlugs(), true);
    }

    public function hasRole(string $slug): bool
    {
        return $this->roles->contains('slug', $slug);
    }

    public function isSuperAdmin(): bool
    {
        return $this->hasRole('super-admin');
    }

    /**
     * Highest approval limit across assigned roles.
     */
    public function approvalLimit(): float
    {
        return (float) $this->roles->max('approval_limit');
    }

    public function canApproveAmount(float $amount): bool
    {
        return $this->isSuperAdmin() || $this->approvalLimit() >= $amount;
    }

    public function primaryRole(): ?Role
    {
        return $this->roles->sortBy('id')->first();
    }

    public function dashboard(): string
    {
        return $this->primaryRole()?->dashboard ?? 'admin';
    }

    public function dashboardLabel(): string
    {
        return config('saccos.dashboard_labels')[$this->dashboard()] ?? 'Dashboard';
    }

    public function isLocked(): bool
    {
        return $this->locked_until !== null && $this->locked_until->isFuture();
    }

    public function initials(): string
    {
        return initials($this->name);
    }

    public function avatarUrl(): ?string
    {
        return $this->avatar_path ? asset('storage/'.$this->avatar_path) : null;
    }
}
