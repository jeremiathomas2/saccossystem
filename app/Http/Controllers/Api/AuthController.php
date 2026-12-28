<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\ApiToken;
use App\Models\LoginHistory;
use App\Models\Member;
use App\Models\User;
use App\Services\MemberAuthService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

class AuthController extends Controller
{
    /**
     * Public bootstrap payload: institution profile and currency.
     */
    public function config(): array
    {
        return [
            'institution' => institution(),
            'currency' => setting('currency', config('saccos.currency', 'TZS')),
        ];
    }

    /**
     * Staff login — username + password against the users table.
     */
    public function staffLogin(Request $request): array
    {
        $credentials = $request->validate([
            'username' => ['required', 'string'],
            'password' => ['required', 'string'],
        ]);

        $security = config('saccos.security');
        $user = User::query()->where('username', $credentials['username'])->first();

        if ($user && $user->isLocked()) {
            throw ValidationException::withMessages([
                'username' => 'This account is locked until '.$user->locked_until->format('H:i').'. Please try again later.',
            ]);
        }

        if (! $user || ! Hash::check($credentials['password'], $user->password)) {
            if ($user) {
                $attempts = (int) $user->failed_login_attempts + 1;
                $user->forceFill([
                    'failed_login_attempts' => $attempts,
                    'locked_until' => $attempts >= $security['max_failed_attempts']
                        ? now()->addMinutes($security['lockout_minutes'])
                        : $user->locked_until,
                ])->save();
            }

            LoginHistory::create([
                'user_id' => $user?->id,
                'username' => $credentials['username'],
                'status' => 'failed',
                'ip' => $request->ip(),
                'user_agent' => substr((string) $request->userAgent(), 0, 255),
                'logged_in_at' => now(),
            ]);

            throw ValidationException::withMessages([
                'username' => 'These credentials do not match our records.',
            ]);
        }

        if (! $user->is_active) {
            throw ValidationException::withMessages([
                'username' => 'Your account is not active. Contact the system administrator.',
            ]);
        }

        $user->forceFill([
            'failed_login_attempts' => 0,
            'locked_until' => null,
            'last_login_at' => now(),
            'last_login_ip' => $request->ip(),
        ])->save();

        LoginHistory::create([
            'user_id' => $user->id,
            'username' => $user->username,
            'status' => 'success',
            'ip' => $request->ip(),
            'user_agent' => substr((string) $request->userAgent(), 0, 255),
            'logged_in_at' => now(),
        ]);

        ActivityLog::record('auth.login', 'Mobile sign-in from '.$request->ip(), $user);

        return $this->tokenResponse($user, 'staff');
    }

    /**
     * Member activation — sets the mobile PIN after verifying member number
     * and the phone number registered on the membership record.
     */
    public function memberActivate(Request $request, MemberAuthService $memberAuth): array
    {
        $data = $request->validate([
            'member_no' => ['required', 'string'],
            'phone' => ['required', 'string'],
            'pin' => ['required', 'string', 'digits_between:4,8'],
        ]);

        $member = $memberAuth->activate($data['member_no'], $data['phone'], $data['pin']);

        return $this->tokenResponse($member, 'member');
    }

    /**
     * Member login — member number + mobile PIN.
     */
    public function memberLogin(Request $request, MemberAuthService $memberAuth): array
    {
        $data = $request->validate([
            'member_no' => ['required', 'string'],
            'pin' => ['required', 'string'],
        ]);

        $member = $memberAuth->loginAttempt($request, $data['member_no'], $data['pin']);

        return $this->tokenResponse($member, 'member');
    }

    public function logout(Request $request): array
    {
        $request->attributes->get('api_token')?->delete();

        return ['message' => 'Signed out.'];
    }

    public function me(Request $request): array
    {
        $principal = $request->attributes->get('api_principal');

        if ($principal instanceof User) {
            return [
                'type' => 'staff',
                'user' => $this->staffPayload($principal),
            ];
        }

        return [
            'type' => 'member',
            'member' => $this->memberPayload($principal),
        ];
    }

    protected function tokenResponse(User|Member $principal, string $type): array
    {
        $token = ApiToken::issue($principal, 'mobile', ['*'], 90);

        return [
            'token' => $token,
            'token_type' => 'Bearer',
            'type' => $type,
            'user' => $principal instanceof User ? $this->staffPayload($principal) : null,
            'member' => $principal instanceof Member ? $this->memberPayload($principal) : null,
        ];
    }

    protected function staffPayload(User $user): array
    {
        return [
            'id' => $user->id,
            'name' => $user->name,
            'username' => $user->username,
            'email' => $user->email,
            'phone' => $user->phone,
            'role' => $user->primaryRole()?->slug,
            'role_name' => $user->primaryRole()?->name,
            'dashboard' => $user->dashboard(),
            'permissions' => $user->isSuperAdmin() ? ['*'] : $user->permissionSlugs(),
            'branch' => $user->branch?->name,
            'avatar_url' => $user->avatar_path ? asset('storage/'.$user->avatar_path) : null,
        ];
    }

    protected function memberPayload(Member $member): array
    {
        $member->loadMissing(['branch', 'organization']);

        return [
            'id' => $member->id,
            'member_no' => $member->member_no,
            'name' => $member->full_name,
            'first_name' => $member->first_name,
            'last_name' => $member->last_name,
            'phone' => $member->phone,
            'email' => $member->email,
            'status' => $member->status,
            'member_category' => $member->member_category,
            'joined_on' => $member->joined_on?->toDateString(),
            'branch' => $member->branch?->name,
            'photo_url' => $member->photo_path ? asset('storage/'.$member->photo_path) : null,
        ];
    }
}
