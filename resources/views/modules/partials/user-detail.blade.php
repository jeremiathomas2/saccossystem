@extends('layouts.app')

@section('content')
@php
    /** @var \App\Models\User $record */
    $record->loadMissing(['roles.permissions', 'branch', 'department']);
    $loginHistory = $record->loginHistories()->latest('logged_in_at')->paginate(10, ['*'], 'logins_page');
    $activity = \App\Models\ActivityLog::query()
        ->where('subject_type', \App\Models\User::class)
        ->where('subject_id', $record->getKey())
        ->with('user')
        ->latest()
        ->paginate(10, ['*'], 'activity_page');
    $permissions = $record->permissionSlugs();
    $status = $record->isLocked() ? 'locked' : ($record->is_active ? 'active' : 'suspended');
@endphp

<div class="filterbar">
    <a class="bt gh" href="{{ route('modules.index', $key) }}">‹ Back to {{ $def['title'] }}</a>
    <span style="flex:1"></span>
    @include('modules.partials.record-bar')
</div>

<div class="g" style="margin-top:14px">
    <div class="c s3 h">
        <div class="lb">Status</div>
        <div class="k"><span class="pill p-{{ status_class($status) }}">{{ ucfirst($status) }}</span></div>
        <span class="dl flat">{{ $record->job_title ?? 'Staff account' }}</span>
    </div>
    <div class="c s3">
        <div class="lb">Last sign in</div>
        <div class="k" style="font-size:20px">{{ $record->last_login_at?->format('d M Y') ?? 'Never' }}</div>
        <span class="dl flat">{{ $record->last_login_at?->format('H:i') }} {{ $record->last_login_ip ? '· '.$record->last_login_ip : '' }}</span>
    </div>
    <div class="c s3">
        <div class="lb">Two-factor auth</div>
        <div class="k" style="font-size:20px">{{ $record->two_factor_enabled ? 'Enabled' : 'Disabled' }}</div>
        <span class="dl flat">{{ $record->failed_login_attempts }} failed attempt{{ $record->failed_login_attempts === 1 ? '' : 's' }}</span>
    </div>
    <div class="c s3">
        <div class="lb">Password</div>
        <div class="k" style="font-size:20px">{{ $record->must_change_password ? 'Change due' : 'Current' }}</div>
        <span class="dl flat">Changed {{ $record->password_changed_at?->format('d M Y') ?? 'never' }}</span>
    </div>

    <div class="c s5">
        <h3>Profile</h3>
        <div class="flex" style="gap:12px;align-items:center;margin-bottom:10px">
            <x-avatar :url="$record->avatarUrl()" :name="$record->name" :initials="$record->initials()" size="lg" />
            <div style="min-width:0">
                <b style="font-size:15px">{{ $record->name }}</b>
                <div class="lb">{{ $record->primaryRole()?->name ?? 'Staff' }} · {{ $record->username }}</div>
            </div>
        </div>
        <div class="row"><div><div class="lb">Full name</div><b>{{ $record->name }}</b></div></div>
        <div class="row"><div><div class="lb">Username</div><b>{{ $record->username }}</b></div></div>
        <div class="row"><div><div class="lb">Email</div><b>{{ $record->email }}</b></div></div>
        <div class="row"><div><div class="lb">Phone</div><b>{{ $record->phone ?? '—' }}</b></div></div>
        <div class="row"><div><div class="lb">Employee no</div><b>{{ $record->employee_no ?? '—' }}</b></div></div>
        <div class="row"><div><div class="lb">Branch</div><b>{{ $record->branch?->name ?? '—' }}</b></div></div>
        <div class="row"><div><div class="lb">Department</div><b>{{ $record->department?->name ?? '—' }}</b></div></div>
        <div class="row"><div><div class="lb">Member since</div><b>{{ $record->created_at?->format('d M Y') ?? '—' }}</b></div></div>
        @if ($record->notes)
            <div class="row"><div><div class="lb">Notes</div><b>{{ $record->notes }}</b></div></div>
        @endif
    </div>

    <div class="c s7">
        <h3>Roles &amp; effective permissions <span class="more">{{ count($permissions) }} permissions</span></h3>
        <div class="flex wrap" style="gap:8px">
            @forelse ($record->roles as $role)
                <span class="dm">{{ $role->name }}</span>
            @empty
                <span class="muted">No roles assigned</span>
            @endforelse
        </div>
        @if (! empty($permissions))
            <div class="flex wrap" style="gap:6px;margin-top:12px">
                @foreach (array_slice($permissions, 0, 30) as $slug)
                    <span class="pill p-in">{{ $slug }}</span>
                @endforeach
                @if (count($permissions) > 30)
                    <span class="pill p-in">+{{ count($permissions) - 30 }} more</span>
                @endif
            </div>
        @endif

        <h3 style="margin-top:20px">Security</h3>
        <div class="row"><div><div class="lb">Account locked until</div><b>{{ $record->isLocked() ? $record->locked_until->format('d M Y H:i') : 'Not locked' }}</b></div></div>
        <div class="row"><div><div class="lb">Failed login attempts</div><b>{{ $record->failed_login_attempts }}</b></div></div>
        <div class="row"><div><div class="lb">Password last changed</div><b>{{ $record->password_changed_at?->format('d M Y H:i') ?? 'Never' }}</b></div></div>
        <div class="row"><div><div class="lb">Must change password</div><b>{{ $record->must_change_password ? 'Yes' : 'No' }}</b></div></div>
    </div>

    <div class="c s12" id="logins">
        <h3>Login history <span class="more">{{ number_format($loginHistory->total()) }} records</span></h3>
        <div class="tw" data-table>
            <table>
                <thead><tr><th>Signed in</th><th>Status</th><th>IP</th><th>User agent</th><th>Signed out</th></tr></thead>
                <tbody>
                    @forelse ($loginHistory as $login)
                        <tr>
                            <td>{{ $login->logged_in_at?->format('d M Y H:i') }}</td>
                            <td><span class="pill p-{{ status_class($login->status) }}">{{ $login->status }}</span></td>
                            <td>{{ $login->ip ?? '—' }}</td>
                            <td class="muted">{{ \Illuminate\Support\Str::limit((string) $login->user_agent, 60) }}</td>
                            <td>{{ $login->logged_out_at?->format('d M Y H:i') ?? '—' }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="5"><div class="empty"><p>No login history recorded.</p></div></td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <x-paginator :paginator="$loginHistory" />
    </div>

    <div class="c s12">
        <h3>Recent activity <span class="more">audit trail for this account</span></h3>
        <div class="tw" data-table>
            <table>
                <thead><tr><th>Time</th><th>Actor</th><th>Action</th><th>Description</th><th>IP</th></tr></thead>
                <tbody>
                    @forelse ($activity as $entry)
                        <tr>
                            <td>{{ $entry->created_at?->format('d M Y H:i') }}</td>
                            <td>{{ $entry->user?->name ?? 'System' }}</td>
                            <td><b>{{ $entry->action }}</b></td>
                            <td>{{ $entry->description }}</td>
                            <td class="muted">{{ $entry->ip ?? '—' }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="5"><div class="empty"><p>No activity recorded for this account.</p></div></td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <x-paginator :paginator="$activity" />
    </div>
</div>
@endsection
