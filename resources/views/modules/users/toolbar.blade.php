@php
    $actor = auth()->user();
    $canCreate = $actor?->isSuperAdmin() || $actor?->hasPermission('staff.create');
    $canManageRoles = $actor?->isSuperAdmin() || $actor?->hasPermission('role.manage');
@endphp
@if ($canCreate)
    <a class="bt" href="{{ route('users.create') }}"><x-icon name="plus" />Create user</a>
@endif
@if ($canManageRoles)
    <a class="bt gh" href="{{ route('settings.index') }}"><x-icon name="set" />Roles &amp; permissions</a>
@endif
