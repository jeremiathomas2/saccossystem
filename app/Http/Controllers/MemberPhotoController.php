<?php

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use App\Models\Member;
use App\Services\ProfilePhotoService;
use Illuminate\Http\Request;

/**
 * Profile photograph endpoints for member records managed in the web panel.
 */
class MemberPhotoController extends Controller
{
    public function update(Request $request, Member $member)
    {
        $this->assertCan('member.update');

        $data = $request->validate(ProfilePhotoService::rules());

        $path = app(ProfilePhotoService::class)->replace($data['photo'], 'members/avatars', $member->photo_path);

        $member->forceFill(['photo_path' => $path])->save();

        ActivityLog::record('member.photo.update', 'Updated profile photo for '.$member->full_name.' ('.$member->member_no.')', $member);

        return back()->with('status', 'Profile photo updated for '.$member->full_name.'.');
    }

    public function destroy(Member $member)
    {
        $this->assertCan('member.update');

        app(ProfilePhotoService::class)->remove($member->photo_path);

        $member->forceFill(['photo_path' => null])->save();

        ActivityLog::record('member.photo.remove', 'Removed profile photo for '.$member->full_name.' ('.$member->member_no.')', $member);

        return back()->with('status', 'Profile photo removed for '.$member->full_name.'.');
    }

    protected function assertCan(string $permission): void
    {
        $user = auth()->user();

        if (! $user || (! $user->isSuperAdmin() && ! $user->hasPermission($permission))) {
            abort(403, 'You do not have permission to update member profiles.');
        }
    }
}
