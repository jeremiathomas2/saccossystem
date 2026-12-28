<?php

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use App\Services\ProfilePhotoService;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

class ProfileController extends Controller
{
    public function show()
    {
        $user = auth()->user()->loadMissing(['roles.permissions', 'branch', 'department', 'loginHistories']);

        return view('profile.index', [
            'user' => $user,
            'tab' => request('tab') === 'account' ? 'account' : 'profile',
            'pageTitle' => 'My profile',
            'pageSubtitle' => 'Your account, role and security settings',
        ]);
    }

    public function update(Request $request)
    {
        $user = auth()->user();

        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:150', Rule::unique('users', 'email')->ignore($user->getKey())],
            'phone' => ['nullable', 'string', 'max:40'],
        ]);

        $user->update($data);

        ActivityLog::record('profile.update', 'Updated their own profile details', $user);

        return redirect()->route('profile.show')->with('status', 'Profile updated successfully.');
    }

    public function updatePhoto(Request $request)
    {
        $user = auth()->user();

        $data = $request->validate(ProfilePhotoService::rules());

        $path = app(ProfilePhotoService::class)->replace($data['photo'], 'staff/avatars', $user->avatar_path);

        $user->forceFill(['avatar_path' => $path])->save();

        ActivityLog::record('profile.photo', 'Updated their profile photo', $user);

        return redirect()->route('profile.show')->with('status', 'Profile photo updated successfully.');
    }

    public function destroyPhoto()
    {
        $user = auth()->user();

        app(ProfilePhotoService::class)->remove($user->avatar_path);

        $user->forceFill(['avatar_path' => null])->save();

        ActivityLog::record('profile.photo.remove', 'Removed their profile photo', $user);

        return redirect()->route('profile.show')->with('status', 'Profile photo removed.');
    }

    public function updatePassword(Request $request)
    {
        $user = auth()->user();

        $request->validate([
            'current_password' => ['required', 'current_password'],
            'password' => [
                'required',
                'confirmed',
                Password::min((int) config('saccos.security.password_min_length', 12)),
            ],
        ]);

        $user->update([
            'password' => $request->string('password')->toString(),
            'password_changed_at' => now(),
            'must_change_password' => false,
            'failed_login_attempts' => 0,
            'locked_until' => null,
        ]);

        ActivityLog::record('profile.password', 'Changed their own password', $user);

        return redirect()->route('profile.show', ['tab' => 'account'])->with('status', 'Password changed successfully.');
    }
}
