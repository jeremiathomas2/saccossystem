@php
    $actor = auth()->user();
    $canRegister = $actor?->isSuperAdmin() || $actor?->hasPermission('member.create');
@endphp
@if ($canRegister)
    <a class="bt" href="{{ route('members.register') }}"><x-icon name="plus" />Register member</a>
@endif
<a class="bt gh" href="{{ route('application.create') }}" target="_blank" rel="noopener"><x-icon name="ref" />Online application</a>
