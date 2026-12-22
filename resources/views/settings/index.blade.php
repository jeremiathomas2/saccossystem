@extends('layouts.app')

@section('content')
<div class="g">
    <div class="c s6">
        <h3>Institutional profile</h3>
        @if (session('status'))<div class="alert ok">{{ session('status') }}</div>@endif
        @if ($errors->any())<div class="alert er">{{ $errors->first() }}</div>@endif
        <form method="POST" action="{{ route('settings.update') }}" data-guard>
            @csrf
            @method('PUT')
            <div class="field">
                <label for="name">Registered name <span class="req">*</span></label>
                <input class="inp" id="name" name="name" value="{{ old('name', $organization?->name ?? $institution['name']) }}" required>
            </div>
            <div class="grid2">
                <div class="field"><label for="short_name">Short name</label><input class="inp" id="short_name" name="short_name" value="{{ old('short_name', $organization?->short_name ?? $institution['short_name']) }}"></div>
                <div class="field"><label for="registration_no">Registration number</label><input class="inp" id="registration_no" name="registration_no" value="{{ old('registration_no', $organization?->registration_no ?? $institution['registration_no']) }}"></div>
                <div class="field"><label for="tin">TIN</label><input class="inp" id="tin" name="tin" value="{{ old('tin', $organization?->tin ?? $institution['tin']) }}"></div>
                <div class="field"><label for="email">Email</label><input class="inp" id="email" name="email" type="email" value="{{ old('email', $organization?->email ?? $institution['email']) }}"></div>
                <div class="field"><label for="phone">Phone</label><input class="inp" id="phone" name="phone" value="{{ old('phone', $organization?->phone ?? $institution['phone']) }}"></div>
                <div class="field"><label for="address">Address</label><input class="inp" id="address" name="address" value="{{ old('address', $organization?->address ?? $institution['address']) }}"></div>
                <div class="field"><label for="region">Region</label><input class="inp" id="region" name="region" value="{{ old('region', $organization?->region ?? $institution['region']) }}"></div>
                <div class="field"><label for="district">District</label><input class="inp" id="district" name="district" value="{{ old('district', $organization?->district ?? $institution['district']) }}"></div>
            </div>
            <button class="bt" type="submit">Save profile</button>
        </form>
    </div>

    <div class="c s6">
        <h3>Security parameters <span class="more">read-only</span></h3>
        <div class="row"><div><b>{{ $security['max_failed_attempts'] }}</b><div class="lb">Failed attempts before lockout</div></div></div>
        <div class="row"><div><b>{{ $security['lockout_minutes'] }} minutes</b><div class="lb">Account lockout duration</div></div></div>
        <div class="row"><div><b>{{ $security['session_timeout_minutes'] }} minutes</b><div class="lb">Session inactivity timeout</div></div></div>
        <div class="row"><div><b>{{ $security['password_min_length'] }} characters</b><div class="lb">Minimum password length</div></div></div>
        <div class="row"><div><b>{{ $security['password_expiry_days'] }} days</b><div class="lb">Password expiry</div></div></div>
        <div class="row"><div><b>{{ money_short(0) }}</b><div class="lb">Default currency: {{ config('saccos.currency') }}</div></div></div>
    </div>

    <div class="c s12">
        <h3>Roles &amp; access <span class="more">{{ $roles->count() }} roles</span></h3>
        <div class="tw" data-table>
            <table>
                <thead><tr><th>Role</th><th>Dashboard</th><th>Permissions</th><th>Users</th><th>Approval limit</th></tr></thead>
                <tbody>
                    @foreach ($roles as $role)
                        <tr>
                            <td><b>{{ $role->name }}</b><div class="lb">{{ $role->description }}</div></td>
                            <td>{{ $role->dashboard ? str_replace('_', ' ', ucfirst($role->dashboard)) : '—' }}</td>
                            <td>{{ number_format($role->permissions_count) }}</td>
                            <td>{{ number_format($role->users_count) }}</td>
                            <td>{{ $role->approval_limit > 0 ? money_short($role->approval_limit) : 'Unlimited' }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>

    @if ($settings->isNotEmpty())
        <div class="c s12">
            <h3>Platform settings</h3>
            <div class="tw" data-table>
                <table>
                    <thead><tr><th>Group</th><th>Key</th><th>Value</th><th>Type</th></tr></thead>
                    <tbody>
                        @foreach ($settings as $group => $items)
                            @foreach ($items as $setting)
                                <tr>
                                    <td>{{ $group ?: 'general' }}</td>
                                    <td><b>{{ $setting->key }}</b></td>
                                    <td>{{ $setting->value }}</td>
                                    <td>{{ $setting->type }}</td>
                                </tr>
                            @endforeach
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    @endif

    <div class="c s12">
        <h3>Permission catalogue</h3>
        <div class="g">
            @foreach ($permissionGroups as $group => $permissions)
                <div class="c s4">
                    <h3>{{ $group }} <span class="more">{{ count($permissions) }}</span></h3>
                    @foreach ($permissions as $slug => $label)
                        <div class="row"><div><b>{{ $label }}</b><div class="lb">{{ $slug }}</div></div></div>
                    @endforeach
                </div>
            @endforeach
        </div>
    </div>
</div>
@endsection
