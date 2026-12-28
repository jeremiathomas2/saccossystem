@extends('layouts.app')

@section('content')
@php
    $creating = $mode === 'create';
    $selectedRoles = old('role_ids', $user->roles?->pluck('id')->all() ?? []);
    $minLength = (int) config('saccos.security.password_min_length', 12);
    $actor = auth()->user();
    $canAssignSuperAdmin = $actor?->isSuperAdmin() || $actor?->hasPermission('role.manage');
@endphp

<div class="filterbar">
    <a class="bt gh" href="{{ route('modules.index', 'users') }}">‹ Back to Users &amp; roles</a>
</div>

@if ($errors->has('form'))
    <div class="alert er">{{ $errors->first('form') }}</div>
@endif

<div class="g" style="margin-top:14px">
    <div class="c s8">
        <h3>{{ $creating ? 'Account details' : 'Account details' }}</h3>
        <form method="POST" action="{{ $creating ? route('users.store') : route('users.update', $user) }}" data-guard>
            @csrf
            @unless ($creating) @method('PUT') @endunless
            <div class="grid2">
                <div class="field">
                    <label for="name">Full name <span class="req">*</span></label>
                    <input class="inp" id="name" type="text" name="name" value="{{ old('name', $user->name) }}" required>
                    @error('name')<div class="err">{{ $message }}</div>@enderror
                </div>
                <div class="field">
                    <label for="username">Username <span class="req">*</span></label>
                    <input class="inp" id="username" type="text" name="username" value="{{ old('username', $user->username) }}" required>
                    @error('username')<div class="err">{{ $message }}</div>@enderror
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
                    <label for="employee_no">Employee no</label>
                    <input class="inp" id="employee_no" type="text" name="employee_no" value="{{ old('employee_no', $user->employee_no) }}">
                    @error('employee_no')<div class="err">{{ $message }}</div>@enderror
                </div>
                <div class="field">
                    <label for="job_title">Job title</label>
                    <input class="inp" id="job_title" type="text" name="job_title" value="{{ old('job_title', $user->job_title) }}">
                    @error('job_title')<div class="err">{{ $message }}</div>@enderror
                </div>
                <div class="field">
                    <label for="branch_id">Branch</label>
                    <select class="inp" id="branch_id" name="branch_id">
                        <option value="">— none —</option>
                        @foreach ($branches as $id => $name)
                            <option value="{{ $id }}" @selected((string) old('branch_id', $user->branch_id) === (string) $id)>{{ $name }}</option>
                        @endforeach
                    </select>
                    @error('branch_id')<div class="err">{{ $message }}</div>@enderror
                </div>
                <div class="field">
                    <label for="department_id">Department</label>
                    <select class="inp" id="department_id" name="department_id">
                        <option value="">— none —</option>
                        @foreach ($departments as $id => $name)
                            <option value="{{ $id }}" @selected((string) old('department_id', $user->department_id) === (string) $id)>{{ $name }}</option>
                        @endforeach
                    </select>
                    @error('department_id')<div class="err">{{ $message }}</div>@enderror
                </div>
                <div class="field">
                    <label for="status">Account status <span class="req">*</span></label>
                    <select class="inp" id="status" name="status" required>
                        @foreach (['active' => 'Active', 'suspended' => 'Suspended'] as $value => $label)
                            <option value="{{ $value }}" @selected(old('status', $user->is_active ? 'active' : 'suspended') === $value)>{{ $label }}</option>
                        @endforeach
                    </select>
                    @error('status')<div class="err">{{ $message }}</div>@enderror
                </div>
            </div>

            <h3 style="margin-top:20px">Roles &amp; access</h3>
            <div class="flex wrap" style="gap:10px 18px">
                @foreach ($roles as $role)
                    @php $disabled = $role->slug === 'super-admin' && ! $canAssignSuperAdmin; @endphp
                    <label class="flex" style="gap:6px;align-items:center">
                        <input type="checkbox" name="role_ids[]" value="{{ $role->id }}"
                            @checked(in_array($role->id, array_map('intval', (array) $selectedRoles), true))
                            @disabled($disabled)>
                        <span>{{ $role->name }}</span>
                        @if ($disabled)<span class="muted">(restricted)</span>@endif
                    </label>
                @endforeach
            </div>
            @error('role_ids')<div class="err">{{ $message }}</div>@enderror
            @error('role_ids.*')<div class="err">{{ $message }}</div>@enderror

            <h3 style="margin-top:20px">Security</h3>
            <div class="grid2">
                <div class="field">
                    <label for="password">{{ $creating ? 'Temporary password' : 'New password' }} <span class="req">*</span></label>
                    <div class="pw">
                        <input class="inp" id="password" type="password" name="password" autocomplete="new-password" @if ($creating) required @endif>
                        <button class="tg" type="button" data-pw="password" aria-label="Show password"><x-icon name="eye" /></button>
                    </div>
                    <div class="sub" style="margin-top:4px">Minimum {{ $minLength }} characters.{{ $creating ? '' : ' Leave blank to keep the current password.' }}</div>
                    @error('password')<div class="err">{{ $message }}</div>@enderror
                </div>
                <div class="field">
                    <label>&nbsp;</label>
                    <label class="flex" style="gap:8px;align-items:center;padding-top:8px">
                        <input type="checkbox" name="must_change_password" value="1" @checked(old('must_change_password', $creating ? true : $user->must_change_password))>
                        <span>Require password change at next sign-in</span>
                    </label>
                    @error('must_change_password')<div class="err">{{ $message }}</div>@enderror
                </div>
            </div>

            <div class="field" style="margin-top:14px">
                <label for="notes">Notes</label>
                <textarea class="inp" id="notes" name="notes" rows="3">{{ old('notes', $user->notes) }}</textarea>
                @error('notes')<div class="err">{{ $message }}</div>@enderror
            </div>

            <button class="bt" type="submit" style="margin-top:10px">{{ $creating ? 'Create user' : 'Save changes' }}</button>
        </form>
    </div>

    <div class="c s4">
        @unless ($creating)
            <h3>Profile photo</h3>
            @include('partials.photo-upload', [
                'subject' => $user,
                'uploadUrl' => route('users.photo', $user),
                'removeUrl' => route('users.photo.destroy', $user),
            ])
            <div class="sep" style="margin:16px 0"></div>
        @endunless
        <h3>Before you save</h3>
        <div class="row"><div><div class="lb">Username</div><b>Used to sign in — must be unique</b></div></div>
        <div class="row"><div><div class="lb">Email</div><b>Must be unique across all accounts</b></div></div>
        <div class="row"><div><div class="lb">Roles</div><b>Permissions are inherited from the assigned roles</b></div></div>
        @unless ($creating)
            <div class="row"><div><div class="lb">Member since</div><b>{{ $user->created_at?->format('d M Y') ?? '—' }}</b></div></div>
            <div class="row"><div><div class="lb">Last sign in</div><b>{{ $user->last_login_at?->format('d M Y H:i') ?? 'Never' }}</b></div></div>
            <div class="row"><div><div class="lb">Two-factor</div><b>{{ $user->two_factor_enabled ? 'Enabled' : 'Disabled' }}</b></div></div>
            @if ($user->isLocked())
                <div class="row"><div><div class="lb">Locked until</div><b>{{ $user->locked_until->format('d M Y H:i') }}</b></div></div>
            @endif
        @endunless
    </div>
</div>
@endsection
