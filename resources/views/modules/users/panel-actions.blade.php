@php
    /** @var \App\Models\User $user */
    $actor = auth()->user();
    $isSelf = $actor?->is($user);
    $targetIsSuperAdmin = $user->isSuperAdmin();
    $can = fn (string $permission) => $actor?->isSuperAdmin() || $actor?->hasPermission($permission);
    $canTouchTarget = ! $targetIsSuperAdmin || $actor?->isSuperAdmin();
@endphp
@if ($can('staff.update') && $canTouchTarget)
    <a class="bt gh" href="{{ route('users.edit', $user) }}"><x-icon name="set" />Edit</a>
@endif
@if ($can('staff.suspend') && $canTouchTarget && ! $isSelf)
    @if ($user->is_active)
        <form method="POST" action="{{ route('users.suspend', $user) }}" data-confirm="Suspend {{ $user->username }}?" style="display:inline">@csrf
            <button class="bt gh" type="submit"><x-icon name="x" />Suspend</button>
        </form>
    @else
        <form method="POST" action="{{ route('users.reactivate', $user) }}" data-confirm="Reactivate {{ $user->username }}?" style="display:inline">@csrf
            <button class="bt gh" type="submit"><x-icon name="ck" />Reactivate</button>
        </form>
    @endif
@endif
@if ($can('staff.update') && $canTouchTarget && ($user->isLocked() || $user->failed_login_attempts > 0))
    <form method="POST" action="{{ route('users.unlock', $user) }}" data-confirm="Clear lockout for {{ $user->username }}?" style="display:inline">@csrf
        <button class="bt gh" type="submit"><x-icon name="lg" />Unlock</button>
    </form>
@endif
@if ($can('staff.update') && $canTouchTarget && $user->two_factor_enabled)
    <form method="POST" action="{{ route('users.mfa.disable', $user) }}" data-confirm="Disable MFA for {{ $user->username }}?" style="display:inline">@csrf
        <button class="bt gh" type="submit"><x-icon name="x" />Disable MFA</button>
    </form>
@endif
@if ($can('staff.update') && $canTouchTarget && ! $isSelf)
    <form method="POST" action="{{ route('users.password.reset', $user) }}" data-confirm="Generate a temporary password for {{ $user->username }}?" style="display:inline">@csrf
        <button class="bt gh" type="submit"><x-icon name="ref" />Reset password</button>
    </form>
@endif
@if ($can('staff.delete') && $canTouchTarget && ! $isSelf)
    <form method="POST" action="{{ route('users.destroy', $user) }}" data-confirm="Permanently delete {{ $user->name }}?" style="display:inline">@csrf @method('DELETE')
        <button class="bt gh" type="submit"><x-icon name="x" />Delete</button>
    </form>
@endif
