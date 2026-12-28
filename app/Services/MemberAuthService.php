<?php

namespace App\Services;

use App\Models\ActivityLog;
use App\Models\LoginHistory;
use App\Models\Member;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

/**
 * Member portal authentication: activation (member number + registered phone
 * + new PIN) and sign-in (member number + PIN). Shared by the web portal and
 * the mobile API so both enforce identical rules.
 */
class MemberAuthService
{
    /**
     * Activate a membership for portal/mobile use by verifying the member
     * number and the phone number held on the membership record, then storing
     * the chosen PIN.
     *
     * @throws ValidationException
     */
    public function activate(string $memberNo, string $phone, string $pin): Member
    {
        $member = Member::query()->where('member_no', $memberNo)->first();

        if (! $member || $member->status !== 'active') {
            throw ValidationException::withMessages([
                'member_no' => 'We could not find an active membership with that number.',
            ]);
        }

        $registered = preg_replace('/\D+/', '', (string) $member->phone);
        $given = preg_replace('/\D+/', '', $phone);

        if ($registered === '' || ! hash_equals($registered, $given)) {
            throw ValidationException::withMessages([
                'phone' => 'The phone number does not match our records.',
            ]);
        }

        $member->forceFill([
            'mobile_pin' => $pin,
            'mobile_pin_set_at' => now(),
        ])->save();

        ActivityLog::record('member.mobile.activate', 'Mobile PIN set for '.$member->member_no, $member);

        return $member;
    }

    /**
     * Verify member number + PIN, record the login history and return the
     * member ready to be signed in on a guard.
     *
     * @throws ValidationException
     */
    public function loginAttempt(Request $request, string $memberNo, string $pin): Member
    {
        $member = Member::query()->where('member_no', $memberNo)->first();

        if (! $member) {
            $this->recordHistory($request, 'member:'.$memberNo, 'failed');

            throw ValidationException::withMessages([
                'member_no' => 'Member number or PIN is incorrect.',
            ]);
        }

        if (! $member->mobile_pin) {
            $this->recordHistory($request, 'member:'.$member->member_no, 'failed');

            throw ValidationException::withMessages([
                'member_no' => 'This account has not been activated yet. Set your PIN on the Activate account page.',
            ]);
        }

        if (! Hash::check($pin, $member->mobile_pin)) {
            $this->recordHistory($request, 'member:'.$member->member_no, 'failed');

            throw ValidationException::withMessages([
                'member_no' => 'Member number or PIN is incorrect.',
            ]);
        }

        if ($member->status !== 'active') {
            throw ValidationException::withMessages([
                'member_no' => 'This membership is not active. Contact the SACCOS office.',
            ]);
        }

        $member->forceFill(['mobile_last_login_at' => now()])->save();

        $this->recordHistory($request, 'member:'.$member->member_no, 'success');

        ActivityLog::record('auth.login', 'Member sign-in '.$member->member_no, $member);

        return $member;
    }

    protected function recordHistory(Request $request, string $username, string $status): void
    {
        LoginHistory::create([
            'username' => $username,
            'status' => $status,
            'ip' => $request->ip(),
            'user_agent' => substr((string) $request->userAgent(), 0, 255),
            'logged_in_at' => now(),
        ]);
    }
}
