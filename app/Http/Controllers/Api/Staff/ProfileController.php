<?php

namespace App\Http\Controllers\Api\Staff;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\ProfilePhotoService;
use Illuminate\Http\Request;

class ProfileController extends Controller
{
    public function show(Request $request): array
    {
        /** @var User $user */
        $user = $request->attributes->get('api_principal');

        return [
            'data' => [
                'id' => $user->id,
                'name' => $user->name,
                'username' => $user->username,
                'email' => $user->email,
                'phone' => $user->phone,
                'employee_no' => $user->employee_no,
                'job_title' => $user->job_title,
                'avatar_url' => $user->avatar_path ? asset('storage/'.$user->avatar_path) : null,
            ],
        ];
    }

    /**
     * Upload or replace the staff member's profile photo.
     */
    public function updatePhoto(Request $request): array
    {
        /** @var User $user */
        $user = $request->attributes->get('api_principal');

        $data = $request->validate(ProfilePhotoService::rules());

        $path = app(ProfilePhotoService::class)->replace($data['photo'], 'staff/avatars', $user->avatar_path);

        $user->forceFill(['avatar_path' => $path])->save();

        return [
            'message' => 'Profile photo updated.',
            'avatar_url' => asset('storage/'.$path),
        ];
    }
}
