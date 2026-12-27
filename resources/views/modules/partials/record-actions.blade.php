{{-- Renders the lifecycle action buttons declared in $def['actions'] for one
     record. Pass $variant = 'menu' (row dropdown items) or 'panel' (drawer
     buttons). Actions with 'fields' open a drawer rendered by action-drawers. --}}
@php
    $actor = auth()->user();
    $moduleActions = collect($def['actions'] ?? [])->filter(function ($spec) use ($record, $actor) {
        if (isset($spec['visible']) && is_callable($spec['visible']) && ! $spec['visible']($record)) {
            return false;
        }
        $perm = $spec['permission'] ?? null;

        return $perm === null || $actor?->isSuperAdmin() || $actor?->hasPermission($perm);
    });
@endphp
@foreach ($moduleActions as $akey => $spec)
    @php
        $hasFields = ! empty($spec['fields']);
        $drawerId = 'dr-act-'.$key.'-'.$record->getKey().'-'.$akey;
        $confirm = $spec['confirm'] ?? 'Run '.$spec['label'].'?';
    @endphp
    @if ($variant === 'menu')
        @if ($hasFields)
            <button type="button" data-drawer="{{ $drawerId }}" role="menuitem"><x-icon name="set" /><span>{{ $spec['label'] }}</span></button>
        @else
            <form method="POST" action="{{ route('modules.action', [$key, $record->getKey(), $akey]) }}" data-confirm="{{ $confirm }}">@csrf
                <button type="submit" role="menuitem"><x-icon name="ref" /><span>{{ $spec['label'] }}</span></button>
            </form>
        @endif
    @elseif ($hasFields)
        <button class="bt gh" type="button" data-drawer="{{ $drawerId }}"><x-icon name="set" />{{ $spec['label'] }}</button>
    @else
        <form method="POST" action="{{ route('modules.action', [$key, $record->getKey(), $akey]) }}" data-confirm="{{ $confirm }}" style="display:inline">@csrf
            <button class="bt gh" type="submit"><x-icon name="ref" />{{ $spec['label'] }}</button>
        </form>
    @endif
@endforeach
