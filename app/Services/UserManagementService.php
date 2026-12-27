<?php

namespace App\Services;

use App\Models\ActivityLog;
use App\Models\Role;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use RuntimeException;

/**
 * Staff account administration: creation, profile updates, role assignment
 * and account lifecycle (suspension, lockouts, MFA, password resets).
 */
class UserManagementService
{
    /**
     * Validation rules shared by the create and update endpoints.
     *
     * @return array<string, array<int, mixed>>
     */
    public static function rules(?User $user = null): array
    {
        $minLength = (int) config('saccos.security.password_min_length', 12);

        return [
            'name' => ['required', 'string', 'max:255'],
            'username' => ['required', 'string', 'max:100', 'alpha_dash', Rule::unique('users', 'username')->ignore($user?->id)],
            'email' => ['required', 'email', 'max:255', Rule::unique('users', 'email')->ignore($user?->id)],
            'phone' => ['nullable', 'string', 'max:50'],
            'employee_no' => ['nullable', 'string', 'max:50', Rule::unique('users', 'employee_no')->ignore($user?->id)],
            'job_title' => ['nullable', 'string', 'max:150'],
            'branch_id' => ['nullable', 'integer', 'exists:branches,id'],
            'department_id' => ['nullable', 'integer', 'exists:departments,id'],
            'status' => ['required', Rule::in(['active', 'suspended'])],
            'role_ids' => ['nullable', 'array'],
            'role_ids.*' => ['integer', 'exists:roles,id'],
            'password' => [$user ? 'nullable' : 'required', 'string', 'min:'.$minLength],
            'must_change_password' => ['nullable', 'boolean'],
            'notes' => ['nullable', 'string', 'max:5000'],
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public static function create(array $data): User
    {
        self::assertCanAssignRoles($data['role_ids'] ?? []);

        return DB::transaction(function () use ($data) {
            $user = User::create([
                'name' => $data['name'],
                'username' => $data['username'],
                'email' => $data['email'],
                'phone' => $data['phone'] ?? null,
                'employee_no' => $data['employee_no'] ?? null,
                'job_title' => $data['job_title'] ?? null,
                'branch_id' => $data['branch_id'] ?? null,
                'department_id' => $data['department_id'] ?? null,
                'notes' => $data['notes'] ?? null,
                'password' => $data['password'],
                'status' => $data['status'],
                'is_active' => $data['status'] === 'active',
                'email_verified_at' => now(),
                'must_change_password' => (bool) ($data['must_change_password'] ?? true),
                'password_changed_at' => now(),
            ]);

            $user->roles()->sync(self::roleIds($data['role_ids'] ?? []));

            ActivityLog::record('user.create', 'Created staff account '.$user->username, $user);

            return $user;
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public static function update(User $user, array $data): User
    {
        $actor = auth()->user();
        $roleIds = self::roleIds($data['role_ids'] ?? []);

        if ($user->isSuperAdmin() && ! $actor?->isSuperAdmin()) {
            throw ValidationException::withMessages([
                'role_ids' => 'Only a super administrator can modify a super administrator account.',
            ]);
        }

        self::assertCanAssignRoles($roleIds, $user);

        if ($user->isSuperAdmin() && ! in_array(self::superAdminRoleId(), $roleIds, true)) {
            self::assertNotLastActiveSuperAdmin($user);
        }

        return DB::transaction(function () use ($user, $data, $roleIds) {
            $user->fill([
                'name' => $data['name'],
                'username' => $data['username'],
                'email' => $data['email'],
                'phone' => $data['phone'] ?? null,
                'employee_no' => $data['employee_no'] ?? null,
                'job_title' => $data['job_title'] ?? null,
                'branch_id' => $data['branch_id'] ?? null,
                'department_id' => $data['department_id'] ?? null,
                'notes' => $data['notes'] ?? null,
                'status' => $data['status'],
                'is_active' => $data['status'] === 'active',
            ]);

            if (! empty($data['password'])) {
                $user->password = $data['password'];
                $user->password_changed_at = now();
                $user->must_change_password = (bool) ($data['must_change_password'] ?? true);
                $user->failed_login_attempts = 0;
                $user->locked_until = null;
            }

            $user->save();
            $user->roles()->sync($roleIds);

            ActivityLog::record('user.update', 'Updated staff account '.$user->username, $user);

            return $user->refresh();
        });
    }

    public static function suspend(User $user): User
    {
        self::assertNotSelf($user, 'suspend');
        self::assertNotLastActiveSuperAdmin($user);

        $user->forceFill(['is_active' => false, 'status' => 'suspended'])->save();

        ActivityLog::record('user.suspend', 'Suspended staff account '.$user->username, $user);

        return $user;
    }

    public static function reactivate(User $user): User
    {
        $user->forceFill(['is_active' => true, 'status' => 'active'])->save();

        ActivityLog::record('user.reactivate', 'Reactivated staff account '.$user->username, $user);

        return $user;
    }

    public static function unlock(User $user): User
    {
        $user->forceFill(['locked_until' => null, 'failed_login_attempts' => 0])->save();

        ActivityLog::record('user.unlock', 'Unlocked staff account '.$user->username, $user);

        return $user;
    }

    public static function disableMfa(User $user): User
    {
        $user->forceFill([
            'two_factor_enabled' => false,
            'two_factor_secret' => null,
        ])->save();

        ActivityLog::record('user.mfa.disable', 'Disabled two-factor authentication for '.$user->username, $user);

        return $user;
    }

    /**
     * Reset the account password. Returns the plaintext password that was set —
     * either the supplied one or a freshly generated temporary password.
     */
    public static function resetPassword(User $user, ?string $password = null): string
    {
        self::assertNotSelf($user, 'reset the password for');

        $password ??= Str::password(16);

        $user->forceFill([
            'password' => $password,
            'password_changed_at' => now(),
            'must_change_password' => true,
            'failed_login_attempts' => 0,
            'locked_until' => null,
        ])->save();

        ActivityLog::record('user.password.reset', 'Reset password for staff account '.$user->username, $user);

        return $password;
    }

    public static function delete(User $user): void
    {
        self::assertNotSelf($user, 'delete');
        self::assertNotLastActiveSuperAdmin($user);

        if ($user->isSuperAdmin() && ! auth()->user()?->isSuperAdmin()) {
            throw new RuntimeException('Only a super administrator can delete a super administrator account.');
        }

        ActivityLog::record('user.delete', 'Deleted staff account '.$user->username, $user);

        $user->delete();
    }

    /**
     * Granting the super-admin role requires super-admin or role.manage rights.
     *
     * @param  list<int>  $roleIds
     */
    protected static function assertCanAssignRoles(array $roleIds, ?User $target = null): void
    {
        if (! in_array(self::superAdminRoleId(), array_map('intval', $roleIds), true)) {
            return;
        }

        $actor = auth()->user();

        if (! $actor || (! $actor->isSuperAdmin() && ! $actor->hasPermission('role.manage'))) {
            throw ValidationException::withMessages([
                'role_ids' => 'You do not have permission to assign the super administrator role.',
            ]);
        }

        if ($target?->isSuperAdmin() && ! $actor->isSuperAdmin()) {
            throw ValidationException::withMessages([
                'role_ids' => 'Only a super administrator can modify a super administrator account.',
            ]);
        }
    }

    protected static function assertNotSelf(User $user, string $action): void
    {
        if ($user->is(auth()->user())) {
            throw new RuntimeException("You cannot {$action} your own account.");
        }
    }

    protected static function assertNotLastActiveSuperAdmin(User $user): void
    {
        if (! $user->isSuperAdmin() || ! $user->is_active) {
            return;
        }

        $remaining = User::query()
            ->where('is_active', true)
            ->whereHas('roles', fn ($q) => $q->where('roles.id', self::superAdminRoleId()))
            ->whereKeyNot($user->getKey())
            ->count();

        if ($remaining === 0) {
            throw new RuntimeException('This is the last active super administrator account and cannot be removed.');
        }
    }

    protected static function superAdminRoleId(): int
    {
        return (int) Role::query()->where('slug', 'super-admin')->value('id');
    }

    /**
     * @param  array<int, mixed>  $roleIds
     * @return list<int>
     */
    protected static function roleIds(array $roleIds): array
    {
        return array_values(array_unique(array_map('intval', $roleIds)));
    }
}
