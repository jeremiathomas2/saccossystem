@php
    $staff = auth('web')->user();
    $member = auth('members')->user();
    $isMemberPortal = $member !== null && $staff === null;

    if ($isMemberPortal) {
        $unread = 0;
        $feed = collect();
        $notificationsUrl = '#';
        $roleName = 'Member';
        $memberId = $member->member_no;
        $profileUrl = route('member.profile');
        $logoutUrl = route('member.logout');
        $displayName = $member->full_name;
        $displayEmail = $member->email;
        $avatarUrl = $member->photoUrl();
        $avatarName = $member->full_name;
    } else {
        $user = $staff;
        $unread = $user ? $user->notifications()->whereNull('read_at')->count() : 0;
        $feed = $user ? $user->notifications()->latest()->take(6)->get() : collect();
        $notificationsUrl = route('modules.index', 'notifications');
        $roleName = $user?->primaryRole()?->name ?? 'Staff';
        $memberId = $user?->employee_no ?: ($user ? 'U-'.str_pad((string) $user->getKey(), 5, '0', STR_PAD_LEFT) : '—');
        $profileUrl = route('profile.show');
        $logoutUrl = route('logout');
        $displayName = $user?->name;
        $displayEmail = $user?->email;
        $avatarUrl = $user?->avatarUrl();
        $avatarName = $user?->name;
    }
@endphp
<header>
    <button class="ib" id="mn" title="Show or hide menu" aria-label="Show or hide menu"><svg viewBox="0 0 24 24"><path d="M4 7h16M4 12h16M4 17h16"/></svg></button>
    <div class="ti"><h1>{{ $pageTitle ?? 'Dashboard' }}</h1><div class="sub">{{ $pageSubtitle ?? '' }}</div></div>
    <div class="tools">
        @unless ($isMemberPortal)
        <form class="sr" method="GET" action="{{ route('search') }}" role="search">
            <svg viewBox="0 0 24 24"><circle cx="11" cy="11" r="7"/><path d="m20 20-3.5-3.5"/></svg>
            <input id="q" name="q" value="{{ request('q') }}" placeholder="Search members, loans, journals" aria-label="Global search">
        </form>
        <div class="hd-pop" id="nt">
            <button class="ib" id="bell" type="button" data-hd-pop="nt" aria-haspopup="menu" aria-expanded="false" aria-controls="nt-menu" aria-label="Notifications @if ($unread) ({{ $unread }} unread) @endif">
                <svg viewBox="0 0 24 24"><path d="M6 8a6 6 0 0 1 12 0c0 7 3 9 3 9H3s3-2 3-9M10 21h4"/></svg>
                @if ($unread)<i></i>@endif
            </button>
            <div class="hd-menu" id="nt-menu" role="menu" aria-label="Recent notifications">
                <div class="box">
                    <div class="hd-top">
                        <b>Notifications</b>
                        @if ($unread)<span class="hd-badge">{{ $unread }} unread</span>@endif
                    </div>
                    @forelse ($feed as $note)
                        <a class="nt-item" href="{{ $note->action_url ?: $notificationsUrl }}" role="menuitem">
                            <span class="nt-ic @if (in_array($note->level, ['warning', 'critical'], true)) er @endif"><x-icon name="ntf" /></span>
                            <span class="nt-tx">
                                <b>{{ $note->title }}</b>
                                @if ($note->body)<span class="nt-b">{{ \Illuminate\Support\Str::limit($note->body, 70) }}</span>@endif
                                <time>{{ $note->created_at?->diffForHumans() }}</time>
                            </span>
                            @unless ($note->read_at)<span class="nt-dot" title="Unread"></span>@endunless
                        </a>
                    @empty
                        <div class="nt-empty">Nothing new right now.</div>
                    @endforelse
                    <div class="sep"></div>
                    <a class="pf-item" href="{{ $notificationsUrl }}" role="menuitem"><x-icon name="ntf" /><span>View all notifications</span></a>
                </div>
            </div>
        </div>
        @endunless
        <div class="hd-pop" id="md">
            <button class="ib" id="th" type="button" data-hd-pop="md" aria-haspopup="menu" aria-expanded="false" aria-controls="md-menu" aria-label="Switch theme"><svg viewBox="0 0 24 24"><path d="M21 12.8A9 9 0 1 1 11.2 3a7 7 0 0 0 9.8 9.8z"/></svg></button>
            <div class="hd-menu" id="md-menu" role="menu" aria-label="Appearance">
                <div class="box">
                    <div class="hd-top"><b>Appearance</b></div>
                    <button class="pf-item" type="button" role="menuitemradio" aria-checked="false" data-theme-set="light"><x-icon name="sun" /><span>Light</span><x-icon name="ck" class="ck" /></button>
                    <button class="pf-item" type="button" role="menuitemradio" aria-checked="false" data-theme-set="dark"><x-icon name="moon" /><span>Dark</span><x-icon name="ck" class="ck" /></button>
                    <button class="pf-item" type="button" role="menuitemradio" aria-checked="false" data-theme-set="system"><x-icon name="sys" /><span>System</span><x-icon name="ck" class="ck" /></button>
                </div>
            </div>
        </div>
        <div class="pf" id="pf">
            <button class="av {{ $avatarUrl ? 'av-img' : '' }}" id="pf-btn" type="button" aria-haspopup="menu" aria-expanded="false" aria-controls="pf-menu" title="{{ $displayName }} — {{ $roleName }}">
                @if ($avatarUrl)
                    <img src="{{ $avatarUrl }}" alt="">
                @else
                    {{ initials($avatarName) }}
                @endif
            </button>
            <div class="pf-menu" id="pf-menu" role="menu" aria-label="Account menu">
                <div class="box">
                    <div class="pf-head">
                        <x-avatar :url="$avatarUrl" :name="$avatarName" />
                        <div>
                            <b>{{ $displayName }}</b>
                            <div class="lb">{{ $displayEmail }}</div>
                        </div>
                    </div>
                    <div class="pf-id"><x-icon name="gty" /><span>Role</span><b>{{ $roleName }}</b></div>
                    <div class="pf-id"><x-icon name="mem" /><span>{{ $isMemberPortal ? 'Member no' : 'Member ID' }}</span><b>{{ $memberId }}</b></div>
                    <div class="sep"></div>
                    <a class="pf-item" href="{{ $profileUrl }}" role="menuitem"><x-icon name="usr" /><span>My profile</span></a>
                    @unless ($isMemberPortal)
                    <a class="pf-item" href="{{ route('profile.show', ['tab' => 'account']) }}" role="menuitem"><x-icon name="set" /><span>Account settings</span></a>
                    @endunless
                    <div class="sep"></div>
                    <form method="POST" action="{{ $logoutUrl }}">
                        @csrf
                        <button class="pf-item rd" type="submit" role="menuitem"><x-icon name="out" /><span>Sign out</span></button>
                    </form>
                </div>
            </div>
        </div>
    </div>
</header>
