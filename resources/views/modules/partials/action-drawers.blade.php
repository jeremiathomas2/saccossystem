{{-- Renders one drawer per field-bearing lifecycle action for a record so the
     row menu / panel buttons (data-drawer="dr-act-...") have a target. --}}
@php
    $actor = auth()->user();
@endphp
@foreach (($def['actions'] ?? []) as $akey => $spec)
    @continue(empty($spec['fields']))
    @php
        $visible = ! isset($spec['visible']) || ! is_callable($spec['visible']) || $spec['visible']($record);
        $perm = $spec['permission'] ?? null;
        $allowed = $visible && ($perm === null || $actor?->isSuperAdmin() || $actor?->hasPermission($perm));
    @endphp
    @continue(! $allowed)
    <x-drawer id="dr-act-{{ $key }}-{{ $record->getKey() }}-{{ $akey }}" :title="$spec['label'] ?? 'Action'">
        @if ($errors->has('form'))
            <div class="alert er">{{ $errors->first('form') }}</div>
        @endif
        <form method="POST" action="{{ route('modules.action', [$key, $record->getKey(), $akey]) }}" data-guard>
            @csrf
            @include('modules.partials.fields', ['fields' => $spec['fields'], 'record' => null])
            <button class="bt" type="submit" style="width:100%;justify-content:center;margin-top:8px">{{ $spec['submit'] ?? 'Confirm' }}</button>
        </form>
    </x-drawer>
@endforeach
