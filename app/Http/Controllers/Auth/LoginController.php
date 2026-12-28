<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\LoginHistory;
use App\Models\User;
use App\Services\MemberAuthService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;

class LoginController extends Controller
{
    public function show()
    {
        return view('auth.login', [
            'institution' => institution(),
            'demoPassword' => config('saccos.demo_password'),
            'demoAccounts' => $this->demoAccounts(),
        ]);
    }

    public function store(Request $request, MemberAuthService $memberAuth)
    {
        if ($request->input('account_type') === 'member') {
            return $this->memberLogin($request, $memberAuth);
        }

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

        $remember = $request->boolean('remember');

        if (! $user || ! Auth::attempt(['username' => $credentials['username'], 'password' => $credentials['password']], $remember)) {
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
            Auth::logout();
            throw ValidationException::withMessages([
                'username' => 'Your account is not active. Contact the system administrator.',
            ]);
        }

        $request->session()->regenerate();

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

        ActivityLog::record('auth.login', 'Signed in from '.$request->ip(), $user);

        return redirect()->intended(route('dashboard'))->with('status', 'Welcome back, '.$user->name.'.');
    }

    /**
     * Member portal sign-in — member number + mobile PIN on the members guard.
     */
    protected function memberLogin(Request $request, MemberAuthService $memberAuth)
    {
        $credentials = $request->validate([
            'member_no' => ['required', 'string'],
            'pin' => ['required', 'string'],
            'remember' => ['nullable', 'boolean'],
        ]);

        $member = $memberAuth->loginAttempt($request, $credentials['member_no'], $credentials['pin']);

        Auth::guard('members')->login($member, $request->boolean('remember'));
        $request->session()->regenerate();

        return redirect()->intended(route('member.dashboard'))->with('status', 'Welcome back, '.$member->full_name.'.');
    }

    public function destroy(Request $request)
    {
        $user = $request->user();

        if ($user) {
            LoginHistory::query()
                ->where('user_id', $user->id)
                ->whereNull('logged_out_at')
                ->latest('logged_in_at')
                ->first()
                ?->update(['logged_out_at' => now()]);

            ActivityLog::record('auth.logout', 'Signed out', $user);
        }

        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login')->with('status', 'You have been signed out.');
    }

    /**
     * Seed accounts shown on the login screen for convenience (development only).
     */
    protected function demoAccounts(): array
    {
        if (! app()->environment('local', 'development', 'testing')) {
            return [];
        }

        $usernames = config('saccos.role_usernames');

        return collect(config('saccos.roles'))
            ->map(fn (array $role, string $slug) => [
                'role' => $role['name'],
                'dashboard' => $role['dashboard'],
                'username' => $usernames[$slug] ?? str_replace('-', '', $slug),
            ])
            ->values()
            ->all();
    }
}
