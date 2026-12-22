@php
    $user = auth()->user();
    $moduleRoutes = ['members', 'shares', 'savings', 'deposits', 'loans', 'guarantors', 'accounting', 'cashier', 'banking', 'budget', 'hr', 'procurement', 'assets', 'governance', 'crm', 'audit', 'risk', 'fraud', 'ai', 'portal', 'notifications', 'documents', 'workflows', 'users', 'audit-log'];

    $href = static function (array $item) use ($moduleRoutes) {
        return match ($item['key']) {
            'dashboard' => route('dashboard'),
            'reports' => route('reports.index'),
            'settings' => route('settings.index'),
            'intelligence' => route('settings.intelligence'),
            default => in_array($item['key'], $moduleRoutes, true)
                ? route('modules.index', $item['key'])
                : '#',
        };
    };
@endphp
<nav class="rail" id="rail" aria-label="Main navigation">
    <div class="bn"><div class="logo">S</div><b>{{ config('saccos.institution.short_name') }}</b></div>
    <button class="tg" id="ex" title="Expand or collapse menu" aria-label="Expand or collapse menu"><svg viewBox="0 0 24 24"><path d="m9 6 6 6-6 6"/></svg></button>
    @foreach (config('saccos.nav') as $group)
        @php
            $rows = collect($group['items'])
                ->filter(function ($item) use ($user) {
                    if (empty($item['permission'])) {
                        return true;
                    }

                    return $user && $user->hasPermission($item['permission']);
                })
                ->map(function ($item) use ($moduleRoutes) {
                    $item['active'] = $item['key'] === 'dashboard'
                        ? request()->routeIs('dashboard')
                        : (in_array($item['key'], $moduleRoutes, true)
                            ? request()->routeIs('modules.index') && request()->route('module') === $item['key']
                            : nav_active(array_filter([
                                $item['key'] === 'reports' ? 'reports.*' : null,
                                $item['key'] === 'settings' ? 'settings.index' : null,
                                $item['key'] === 'intelligence' ? 'settings.intelligence' : null,
                            ])));

                    return $item;
                });
            $groupActive = $rows->contains('active', true);
        @endphp
        @continue ($rows->isEmpty())
        <div class="ng {{ $groupActive ? 'act' : '' }}">
            <div class="gt"></div>
            <button class="gh" type="button" aria-expanded="false" aria-controls="ng-{{ $loop->index }}">
                <x-icon :name="$group['icon'] ?? 'o'" />
                <span>{{ $group['group'] }}</span>
                <x-icon name="cv" class="cv" />
            </button>
            <div class="gi" id="ng-{{ $loop->index }}">
                @foreach ($rows as $item)
                    <a class="nb {{ $item['active'] ? 'on' : '' }}" href="{{ $href($item) }}" data-k="{{ $item['key'] }}" data-l="{{ $item['label'] }}" title="{{ $item['label'] }}" aria-label="{{ $item['label'] }}" @if ($item['active']) aria-current="page" @endif>
                        <x-icon :name="$item['icon']" /><span>{{ $item['label'] }}</span>
                    </a>
                @endforeach
            </div>
        </div>
    @endforeach
</nav>
