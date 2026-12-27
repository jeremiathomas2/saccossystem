{{-- Record action bar for full-page record views (modules/show, detail_view).
     Mirrors the right-hand drawer: copy reference, print, module lifecycle
     actions, custom panel actions and generic edit/delete. Includes the
     drawers required by field-bearing actions. Expects $key, $def, $record. --}}
@php
    $heading = \App\Support\Modules::raw($def['columns'][0], $record);
    $heading = is_scalar($heading) ? (string) $heading : '#'.$record->getKey();
    $actor = auth()->user();
    $canManage = fn ($perm) => $perm && ($actor?->isSuperAdmin() || $actor?->hasPermission($perm));
    $managePerm = fn ($flag) => ($def[$flag] ?? null) === true ? ($def['permission'] ?? null) : ($def[$flag] ?? null);
    $panelActions = $def['panel_actions'] ?? null;
@endphp
<div class="flex wrap" style="gap:8px">
    <button class="bt gh" type="button" data-act="copy-ref" data-ref="{{ $heading }}"><x-icon name="copy" />Copy reference</button>
    <button class="bt gh" type="button" data-act="print"><x-icon name="print" />Print</button>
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
