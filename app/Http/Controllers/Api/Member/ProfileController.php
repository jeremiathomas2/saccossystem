<?php

namespace App\Http\Controllers\Api\Member;

use App\Http\Controllers\Controller;
use App\Models\Member;
use App\Services\ProfilePhotoService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

class ProfileController extends Controller
{
    public function show(Request $request): array
    {
        /** @var Member $member */
        $member = $request->attributes->get('api_principal');

        $member->loadMissing(['branch', 'organization', 'nextOfKin']);

        return [
            'data' => [
                'id' => $member->id,
                'member_no' => $member->member_no,
                'name' => $member->full_name,
                'first_name' => $member->first_name,
                'middle_name' => $member->middle_name,
                'last_name' => $member->last_name,
                'gender' => $member->gender,
                'date_of_birth' => $member->date_of_birth?->toDateString(),
                'marital_status' => $member->marital_status,
                'phone' => $member->phone,
                'alt_phone' => $member->alt_phone,
                'email' => $member->email,
                'address' => $member->address,
                'region' => $member->region,
                'district' => $member->district,
                'occupation' => $member->occupation,
                'member_category' => $member->member_category,
                'status' => $member->status,
                'joined_on' => $member->joined_on?->toDateString(),
                'branch' => $member->branch?->name,
                'organization' => $member->organization?->name,
                'photo_url' => $member->photo_path ? asset('storage/'.$member->photo_path) : null,
                'next_of_kin' => $member->nextOfKin->map(fn ($k) => [
                    'name' => $k->name,
                    'relationship' => $k->relationship,
                    'phone' => $k->phone,
                ])->all(),
            ],
        ];
    }

    /**
     * Upload or replace the member's profile photo.
     */
    public function updatePhoto(Request $request): array
    {
        /** @var Member $member */
        $member = $request->attributes->get('api_principal');

        $data = $request->validate(ProfilePhotoService::rules());

        $path = app(ProfilePhotoService::class)->replace($data['photo'], 'members/avatars', $member->photo_path);

        $member->forceFill(['photo_path' => $path])->save();

        return [
            'message' => 'Profile photo updated.',
            'photo_url' => asset('storage/'.$path),
        ];
    }

    /**
     * Change the mobile PIN. Requires the current PIN.
     */
    public function updatePin(Request $request): array
    {
        /** @var Member $member */
        $member = $request->attributes->get('api_principal');

        $data = $request->validate([
            'current_pin' => ['required', 'string'],
            'new_pin' => ['required', 'string', 'digits_between:4,8', 'different:current_pin'],
        ]);

        if (! $member->mobile_pin || ! Hash::check($data['current_pin'], $member->mobile_pin)) {
            throw ValidationException::withMessages([
                'current_pin' => 'The current PIN is incorrect.',
            ]);
        }

        $member->forceFill([
            'mobile_pin' => $data['new_pin'],
            'mobile_pin_set_at' => now(),
        ])->save();

        return ['message' => 'PIN updated.'];
    }
}
