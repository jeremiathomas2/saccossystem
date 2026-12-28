@extends('layouts.app')

@section('content')
@php
    $role = $user->primaryRole();
    $memberId = $user->employee_no ?: 'U-'.str_pad((string) $user->getKey(), 5, '0', STR_PAD_LEFT);
    $permissions = $user->permissionSlugs();
@endphp

<div class="tabs">
    <a class="{{ $tab === 'profile' ? 'on' : '' }}" href="{{ route('profile.show') }}">Profile</a>
    <a class="{{ $tab === 'account' ? 'on' : '' }}" href="{{ route('profile.show', ['tab' => 'account']) }}">Account settings</a>
</div>

@if ($tab === 'account')
    <div class="g" style="margin-top:14px">
        <div class="c s6">
            <h3>Change password</h3>
            <form method="POST" action="{{ route('profile.password') }}">
                @csrf
                @method('PUT')
                <div class="field">
                    <label for="current_password">Current password</label>
                    <div class="pw">
                        <input class="inp" id="current_password" type="password" name="current_password" autocomplete="current-password" required>
                        <button class="tg" type="button" data-pw="current_password" aria-label="Show password"><x-icon name="eye" /></button>
                    </div>
                    @error('current_password')<div class="err">{{ $message }}</div>@enderror
                </div>
                <div class="grid2">
                    <div class="field">
                        <label for="password">New password</label>
                        <div class="pw">
                            <input class="inp" id="password" type="password" name="password" autocomplete="new-password" required>
                            <button class="tg" type="button" data-pw="password" aria-label="Show password"><x-icon name="eye" /></button>
                        </div>
                        @error('password')<div class="err">{{ $message }}</div>@enderror
                    </div>
                    <div class="field">
                        <label for="password_confirmation">Confirm new password</label>
                        <div class="pw">
                            <input class="inp" id="password_confirmation" type="password" name="password_confirmation" autocomplete="new-password" required>
                            <button class="tg" type="button" data-pw="password_confirmation" aria-label="Show password"><x-icon name="eye" /></button>
                        </div>
                    </div>
                </div>
                <p class="sub">Minimum {{ config('saccos.security.password_min_length', 12) }} characters. Passwords expire every {{ config('saccos.security.password_expiry_days', 90) }} days.</p>
                <button class="bt" type="submit" style="margin-top:10px">Update password</button>
            </form>
        </div>

        <div class="c s6">
            <h3>Account &amp; security</h3>
            <div class="row"><div><div class="lb">Username</div><b>{{ $user->username }}</b></div></div>
            <div class="row"><div><div class="lb">Email</div><b>{{ $user->email }}</b></div></div>
            <div class="row"><div><div class="lb">Member ID</div><b>{{ $memberId }}</b></div></div>
            <div class="row"><div><div class="lb">Role</div><b>{{ $role?->name ?? 'Staff' }}</b></div></div>
            <div class="row"><div><div class="lb">Password changed</div><b>{{ $user->password_changed_at?->format('d M Y H:i') ?? 'Never' }}</b></div></div>
            <div class="row"><div><div class="lb">Last sign in</div><b>{{ $user->last_login_at?->format('d M Y H:i') ?? '—' }} @if ($user->last_login_ip)<span class="muted">· {{ $user->last_login_ip }}</span>@endif</b></div></div>
            <div class="row"><div><div class="lb">Two-factor authentication</div><b>{{ $user->two_factor_enabled ? 'Enabled' : 'Disabled' }}</b></div></div>
            <div class="row"><div><div class="lb">Approval limit</div><b>{{ money_short($user->approvalLimit()) }}</b></div></div>
        </div>
    </div>
@else
    <div class="g" style="margin-top:14px">
        <div class="c s4">
            <div class="flex" style="gap:14px;align-items:center;margin-bottom:14px">
                <x-avatar :url="$user->avatarUrl()" :name="$user->name" :initials="$user->initials()" size="xl" />
                <div style="min-width:0">
                    <b style="font-size:16px">{{ $user->name }}</b>
                    <div class="lb">{{ $role?->name ?? 'Staff' }}</div>
                </div>
            </div>
            @include('partials.photo-upload', [
                'subject' => $user,
                'uploadUrl' => route('profile.photo'),
                'removeUrl' => route('profile.photo.destroy'),
            ])
            <div class="sep" style="margin:16px 0"></div>
            <div class="row"><div><div class="lb">Member ID</div><b>{{ $memberId }}</b></div></div>
            <div class="row"><div><div class="lb">Branch</div><b>{{ $user->branch?->name ?? '—' }}</b></div></div>
            <div class="row"><div><div class="lb">Department</div><b>{{ $user->department?->name ?? '—' }}</b></div></div>
            <div class="row"><div><div class="lb">Job title</div><b>{{ $user->job_title ?? '—' }}</b></div></div>
            <div class="row"><div><div class="lb">Status</div><x-pill :status="$user->status" /></div></div>
            <div class="row"><div><div class="lb">Member since</div><b>{{ $user->created_at?->format('d M Y') ?? '—' }}</b></div></div>
            <a class="bt gh" href="{{ route('profile.show', ['tab' => 'account']) }}" style="margin-top:14px"><x-icon name="set" />Account settings</a>
        </div>

        <div class="c s8">
            <h3>Personal details</h3>
            <form method="POST" action="{{ route('profile.update') }}" data-guard>
                @csrf
                @method('PUT')
                <div class="grid2">
                    <div class="field">
                        <label for="name">Full name <span class="req">*</span></label>
                        <input class="inp" id="name" type="text" name="name" value="{{ old('name', $user->name) }}" required>
                        @error('name')<div class="err">{{ $message }}</div>@enderror
                    </div>
                    <div class="field">
                        <label for="email">Email <span class="req">*</span></label>
                        <input class="inp" id="email" type="email" name="email" value="{{ old('email', $user->email) }}" required>
                        @error('email')<div class="err">{{ $message }}</div>@enderror
                    </div>
                    <div class="field">
                        <label for="phone">Phone</label>
                        <input class="inp" id="phone" type="text" name="phone" value="{{ old('phone', $user->phone) }}">
                        @error('phone')<div class="err">{{ $message }}</div>@enderror
                    </div>
                    <div class="field">
                        <label for="username">Username</label>
                        <input class="inp" id="username" type="text" value="{{ $user->username }}" disabled>
                    </div>
                </div>
                <button class="bt" type="submit">Save changes</button>
            </form>

            <h3 style="margin-top:20px">Roles &amp; access <span class="more">{{ count($permissions) }} permissions</span></h3>
            <div class="flex wrap" style="gap:8px">
                @foreach ($user->roles as $assigned)
                    <span class="dm">{{ $assigned->name }}</span>
                @endforeach
            </div>
            @if (! empty($permissions))
                <div class="flex wrap" style="gap:6px;margin-top:12px">
                    @foreach (array_slice($permissions, 0, 24) as $slug)
                        <span class="pill p-in">{{ $slug }}</span>
                    @endforeach
                    @if (count($permissions) > 24)
                        <span class="pill p-in">+{{ count($permissions) - 24 }} more</span>
                    @endif
                </div>
            @endif
        </div>
    </div>
@endif
@endsection
