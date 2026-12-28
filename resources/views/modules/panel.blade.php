{{-- Record detail panel rendered inside the slide-in drawer (#dr). No layout. --}}
@php
    /** @var \Illuminate\Database\Eloquent\Model $record */
    $columns = $def['columns'];
    $heading = \App\Support\Modules::reference($columns[0], $record);
@endphp

<div class="chead" style="margin-bottom:14px">
    <div>
        <h3 style="font-size:16px;font-weight:800;margin:0">{{ $heading }}</h3>
        <div class="sub">{{ $def['title'] }} · record #{{ $record->getKey() }}</div>
    </div>
    <button class="btnicon" type="button" data-close aria-label="Close panel"><x-icon name="x" /></button>
</div>

@foreach ($columns as $col)
    @php
        $type = $col['type'] ?? 'text';
        $raw = \App\Support\Modules::raw($col, $record);
    @endphp
    <div class="row">
        <div style="min-width:0">
            <div class="lb">{{ $col['label'] }}</div>
            @if ($type === 'pill')
                <x-pill :status="is_scalar($raw) ? $raw : null" />
            @elseif ($type === 'avatar' && is_array($raw))
                <span class="av-cell"><x-avatar :url="$raw['url'] ?? null" :name="$raw['name'] ?? ''" :initials="$raw['initials'] ?? null" /><b>{{ $raw['name'] ?? '—' }}</b></span>
            @else
                <b>{{ \App\Support\Modules::value($col, $record) }}</b>
            @endif
        </div>
    </div>
@endforeach

<div class="row">
    <div style="min-width:0">
        <div class="lb">Last updated</div>
        <b>{{ $record->updated_at?->format('d M Y H:i') ?? '—' }}</b>
    </div>
</div>

<div class="flex wrap" style="gap:8px;margin-top:16px">
    @if (! empty($def['detail']))
        <a class="bt" href="{{ route('modules.show', [$key, $record->getKey()]) }}"><x-icon name="doc" />Full record</a>
    @endif
    <button class="bt gh" type="button" data-act="copy-ref" data-ref="{{ $heading }}"><x-icon name="copy" />Copy reference</button>
    <button class="bt gh" type="button" data-act="print"><x-icon name="print" />Print</button>
    @php
        $panelActions = $def['panel_actions'] ?? $def['row_actions'] ?? null;
        $actor = auth()->user();
        $canManage = fn ($perm) => $perm && ($actor?->isSuperAdmin() || $actor?->hasPermission($perm));
        $managePerm = fn ($flag) => ($def[$flag] ?? null) === true ? ($def['permission'] ?? null) : ($def[$flag] ?? null);
    @endphp
    @if (is_callable($panelActions))
        {!! $panelActions($record) !!}
    @endif
    @include('modules.partials.record-actions', ['record' => $record, 'variant' => 'panel'])
    @if (! empty($def['editable']) && $canManage($managePerm('editable')))
        <a class="bt gh" href="{{ route('modules.edit', [$key, $record->getKey()]) }}"><x-icon name="set" />Edit</a>
    @endif
    @if (! empty($def['deletable']) && $canManage($managePerm('deletable')))
        <form method="POST" action="{{ route('modules.destroy', [$key, $record->getKey()]) }}" data-confirm="Delete this record? This cannot be undone." style="display:inline">@csrf @method('DELETE')
            <button class="bt gh" type="submit"><x-icon name="x" />Delete</button>
        </form>
    @endif
</div>

@include('modules.partials.action-drawers', ['record' => $record])

<p class="sub" style="margin-top:14px">Actions taken from this panel are recorded in the audit log with the user, timestamp and reason.</p>
