<?php

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use App\Models\Branch;
use App\Models\Department;
use App\Models\Role;
use App\Models\User;
use App\Services\ProfilePhotoService;
use App\Services\UserManagementService;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

/**
 * Dedicated staff administration endpoints mounted under /m/users/...
 * The generic module registry still owns the listing, filters and export.
 */
class UserManagementController extends Controller
{
    public function create()
    {
        $this->assertCan('staff.create');

        return view('modules.users.form', [
            'user' => new User(['status' => 'active', 'must_change_password' => true]),
            'roles' => $this->roles(),
            'branches' => Branch::query()->orderBy('name')->pluck('name', 'id'),
            'departments' => Department::query()->orderBy('name')->pluck('name', 'id'),
            'mode' => 'create',
            'pageTitle' => 'Create user',
            'pageSubtitle' => 'Register a new staff account',
        ]);
    }

    public function store(Request $request)
    {
        $this->assertCan('staff.create');

        $data = $request->validate(UserManagementService::rules());

        try {
            $user = UserManagementService::create($data);
        } catch (ValidationException $e) {
            throw $e;
        } catch (\Throwable $e) {
            return back()->withInput()->withErrors(['form' => $e->getMessage()]);
        }

        return redirect()
            ->route('modules.index', 'users')
            ->with('status', 'User '.$user->username.' created successfully.');
    }

    public function edit(User $user)
    {
        $this->assertCan('staff.update');
        $this->assertTargetAllowed($user);

        $user->loadMissing('roles');

        return view('modules.users.form', [
            'user' => $user,
            'roles' => $this->roles(),
            'branches' => Branch::query()->orderBy('name')->pluck('name', 'id'),
            'departments' => Department::query()->orderBy('name')->pluck('name', 'id'),
            'mode' => 'edit',
            'pageTitle' => 'Edit user',
            'pageSubtitle' => $user->name.' · @'.$user->username,
        ]);
    }

    public function update(Request $request, User $user)
    {
        $this->assertCan('staff.update');
        $this->assertTargetAllowed($user);

        $data = $request->validate(UserManagementService::rules($user));

        try {
            UserManagementService::update($user, $data);
        } catch (ValidationException $e) {
            throw $e;
        } catch (\Throwable $e) {
            return back()->withInput()->withErrors(['form' => $e->getMessage()]);
        }

        return redirect()
            ->route('modules.index', 'users')
            ->with('status', 'User '.$user->username.' updated successfully.');
    }

    public function suspend(User $user)
    {
        $this->assertTargetAllowed($user);
        $this->assertCan('staff.suspend');

        return $this->lifecycle($user, 'suspend', fn () => UserManagementService::suspend($user), 'Suspended');
    }

    public function reactivate(User $user)
    {
        $this->assertTargetAllowed($user);
        $this->assertCan('staff.suspend');

        return $this->lifecycle($user, 'reactivate', fn () => UserManagementService::reactivate($user), 'Reactivated');
    }

    public function unlock(User $user)
    {
        $this->assertTargetAllowed($user);
        $this->assertCan('staff.update');

        return $this->lifecycle($user, 'unlock', fn () => UserManagementService::unlock($user), 'Unlocked');
    }

    public function disableMfa(User $user)
    {
        $this->assertTargetAllowed($user);
        $this->assertCan('staff.update');

        return $this->lifecycle($user, 'disable MFA for', fn () => UserManagementService::disableMfa($user), 'Disabled MFA for');
    }

    public function resetPassword(Request $request, User $user)
    {
        $this->assertTargetAllowed($user);
        $this->assertCan('staff.update');

        $data = $request->validate([
            'password' => ['nullable', 'string', 'min:'.(int) config('saccos.security.password_min_length', 12)],
        ]);

        return $this->lifecycle(
            $user,
            'reset the password for',
            function () use ($user, $data) {
                $password = UserManagementService::resetPassword($user, $data['password'] ?? null);

                return [$password];
            },
            'Reset password for',
            function (array $result) {
                return ' Temporary password: '.$result[0].' — share it securely; the user must change it at next sign-in.';
            },
        );
    }

    public function destroy(User $user)
    {
        $this->assertCan('staff.delete');
        $this->assertTargetAllowed($user);

        try {
            UserManagementService::delete($user);
        } catch (\Throwable $e) {
            return back()->withErrors(['form' => $e->getMessage()]);
        }

        return redirect()
            ->route('modules.index', 'users')
            ->with('status', 'User '.$user->username.' deleted.');
    }

    /**
     * Run a lifecycle mutation and redirect back with a flash message.
     *
     * @param  callable(): mixed  $action
     * @param  null|callable(array): string  $extraMessage
     */
    protected function lifecycle(User $user, string $verb, callable $action, string $pastTense, ?callable $extraMessage = null)
    {
        try {
            $result = $action();
        } catch (\Throwable $e) {
            return back()->withErrors(['form' => $e->getMessage()]);
        }

        $message = $pastTense.' '.$user->username.'.';
        if ($extraMessage) {
            $message .= $extraMessage(is_array($result) ? $result : []);
        }

        return back()->with('status', $message);
    }

    public function updatePhoto(Request $request, User $user)
    {
        $this->assertCan('staff.update');
        $this->assertTargetAllowed($user);

        $data = $request->validate(ProfilePhotoService::rules());

        $path = app(ProfilePhotoService::class)->replace($data['photo'], 'staff/avatars', $user->avatar_path);

        $user->forceFill(['avatar_path' => $path])->save();

        ActivityLog::record('staff.photo.update', 'Updated profile photo for '.$user->name.' ('.$user->username.')', $user);

        return back()->with('status', 'Profile photo updated for '.$user->name.'.');
    }

    public function destroyPhoto(User $user)
    {
        $this->assertCan('staff.update');
        $this->assertTargetAllowed($user);

        app(ProfilePhotoService::class)->remove($user->avatar_path);

        $user->forceFill(['avatar_path' => null])->save();

        ActivityLog::record('staff.photo.remove', 'Removed profile photo for '.$user->name.' ('.$user->username.')', $user);

        return back()->with('status', 'Profile photo removed for '.$user->name.'.');
    }

    protected function assertCan(string $permission): void
    {
        $user = auth()->user();

        if (! $user || (! $user->isSuperAdmin() && ! $user->hasPermission($permission))) {
            abort(403, 'You do not have permission to manage staff accounts.');
        }
    }

    /**
     * Non-super-admins cannot open or act on super administrator accounts.
     */
    protected function assertTargetAllowed(User $user): void
    {
        $actor = auth()->user();

        if ($user->isSuperAdmin() && ! $actor?->isSuperAdmin()) {
            abort(403, 'Only a super administrator can manage a super administrator account.');
        }
    }

    /**
     * @return Collection<int, Role>
     */
    protected function roles()
    {
        return Role::query()->orderBy('name')->get();
    }
}
