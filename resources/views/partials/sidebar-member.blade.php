@php
    $member = auth('members')->user();

    $memberNav = [
        ['group' => 'My portal', 'icon' => 'o', 'items' => [
            ['key' => 'dashboard', 'label' => 'Dashboard', 'icon' => 'o', 'route' => 'member.dashboard'],
        ]],
        ['group' => 'Accounts', 'icon' => 'sav', 'items' => [
            ['key' => 'savings', 'label' => 'Savings', 'icon' => 'sav', 'route' => 'member.savings'],
            ['key' => 'shares', 'label' => 'Shares', 'icon' => 'shr', 'route' => 'member.shares'],
            ['key' => 'loans', 'label' => 'Loans', 'icon' => 'lon', 'route' => 'member.loans'],
        ]],
        ['group' => 'Services', 'icon' => 'crm', 'items' => [
            ['key' => 'tickets', 'label' => 'Support', 'icon' => 'crm', 'route' => 'member.tickets'],
        ]],
        ['group' => 'Membership', 'icon' => 'mem', 'items' => [
            ['key' => 'profile', 'label' => 'My profile', 'icon' => 'mem', 'route' => 'member.profile'],
        ]],
    ];
@endphp
<nav class="rail" id="rail" aria-label="Member navigation">
    <div class="bn"><div class="logo">S</div><b>{{ institution('short_name') }}</b></div>
    <button class="tg" id="ex" title="Expand or collapse menu" aria-label="Expand or collapse menu"><svg viewBox="0 0 24 24"><path d="m9 6 6 6-6 6"/></svg></button>
    @foreach ($memberNav as $group)
        @php $groupActive = collect($group['items'])->contains(fn ($item) => request()->routeIs($item['route'])); @endphp
        <div class="ng open {{ $groupActive ? 'act' : '' }}">
            <div class="gt"></div>
            <button class="gh" type="button" aria-expanded="true" aria-controls="mng-{{ $loop->index }}">
                <x-icon :name="$group['icon']" />
                <span>{{ $group['group'] }}</span>
                <x-icon name="cv" class="cv" />
            </button>
            <div class="gi" id="mng-{{ $loop->index }}">
                @foreach ($group['items'] as $item)
                    @php $active = request()->routeIs($item['route']); @endphp
                    <a class="nb {{ $active ? 'on' : '' }}" href="{{ route($item['route']) }}" data-k="{{ $item['key'] }}" data-l="{{ $item['label'] }}" title="{{ $item['label'] }}" aria-label="{{ $item['label'] }}" @if ($active) aria-current="page" @endif>
                        <x-icon :name="$item['icon']" /><span>{{ $item['label'] }}</span>
                    </a>
                @endforeach
            </div>
        </div>
    @endforeach
    <div class="ng open">
        <div class="gt"></div>
        <form method="POST" action="{{ route('member.logout') }}">
            @csrf
            <button class="gh" type="submit" style="width:100%;text-align:left">
                <x-icon name="out" /><span>Sign out</span>
            </button>
        </form>
    </div>
</nav>
