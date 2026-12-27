@php
    /** @var \App\Models\User $user */
    $actor = auth()->user();
    $isSelf = $actor?->is($user);
    $targetIsSuperAdmin = $user->isSuperAdmin();
    $can = fn (string $permission) => $actor?->isSuperAdmin() || $actor?->hasPermission($permission);
    $canTouchTarget = ! $targetIsSuperAdmin || $actor?->isSuperAdmin();
@endphp
@if ($can('staff.update') && $canTouchTarget)
    <a href="{{ route('users.edit', $user) }}" role="menuitem"><x-icon name="set" /><span>Edit user</span></a>
@endif
@if ($can('staff.suspend') && $canTouchTarget && ! $isSelf)
    @if ($user->is_active)
        <form method="POST" action="{{ route('users.suspend', $user) }}" data-confirm="Suspend {{ $user->username }}? They will be signed out and unable to log in.">@csrf
            <button type="submit" role="menuitem"><x-icon name="x" /><span>Suspend</span></button>
        </form>
    @else
        <form method="POST" action="{{ route('users.reactivate', $user) }}" data-confirm="Reactivate {{ $user->username }}?">@csrf
            <button type="submit" role="menuitem"><x-icon name="ck" /><span>Reactivate</span></button>
        </form>
    @endif
@endif
@if ($can('staff.update') && $canTouchTarget && ($user->isLocked() || $user->failed_login_attempts > 0))
    <form method="POST" action="{{ route('users.unlock', $user) }}" data-confirm="Clear the lockout and failed attempts for {{ $user->username }}?">@csrf
        <button type="submit" role="menuitem"><x-icon name="lg" /><span>Unlock account</span></button>
    </form>
@endif
@if ($can('staff.update') && $canTouchTarget && $user->two_factor_enabled)
    <form method="POST" action="{{ route('users.mfa.disable', $user) }}" data-confirm="Disable two-factor authentication for {{ $user->username }}?">@csrf
        <button type="submit" role="menuitem"><x-icon name="x" /><span>Disable MFA</span></button>
    </form>
@endif
@if ($can('staff.update') && $canTouchTarget && ! $isSelf)
    <form method="POST" action="{{ route('users.password.reset', $user) }}" data-confirm="Generate a temporary password for {{ $user->username }}?">@csrf
        <button type="submit" role="menuitem"><x-icon name="ref" /><span>Reset password</span></button>
    </form>
@endif
<a href="{{ route('modules.show', ['users', $user->getKey()]).'#logins' }}" role="menuitem"><x-icon name="lg" /><span>Login history</span></a>
@if ($can('staff.delete') && $canTouchTarget && ! $isSelf)
    <div class="sep"></div>
    <form method="POST" action="{{ route('users.destroy', $user) }}" data-confirm="Permanently delete {{ $user->name }} ({{ $user->username }})? This cannot be undone.">@csrf @method('DELETE')
        <button type="submit" role="menuitem" class="rd"><x-icon name="x" /><span>Delete user</span></button>
    </form>
@endif
