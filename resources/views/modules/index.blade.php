@extends('layouts.app')

@section('content')
@php
    $form = $def['form'] ?? null;
    $sortable = $def['sort'] ?? [];
    $currentSort = $sort;
    $currentDir = $dir;
    $hasFilters = $search !== '' || collect($def['filters'] ?? [])->keys()->contains(fn ($f) => request()->filled($f));
    $firstColumn = $def['columns'][0];
    $actor = auth()->user();
    $canManage = fn ($perm) => $perm && ($actor?->isSuperAdmin() || $actor?->hasPermission($perm));
    $managePerm = fn ($flag) => ($def[$flag] ?? null) === true ? ($def['permission'] ?? null) : ($def[$flag] ?? null);
@endphp

<div class="g">
    @foreach ($kpis as $kpi)
        <x-kpi :label="$kpi['label']" :value="$kpi['value']" :highlight="! empty($kpi['highlight'])" />
    @endforeach
</div>

@isset($def['extras'])
    <div class="g" style="margin-top:14px">@include($def['extras'])</div>
@endisset

<div class="c s12" style="margin-top:14px">
    <div class="chead">
        <h3>{{ $def['title'] }}</h3>
        <div class="flex" style="gap:10px">
            <span class="more">{{ number_format($rows->total()) }} records</span>
            <span class="mnu">
                <button class="btnicon" type="button" data-menu aria-label="Module actions for {{ $def['title'] }}" aria-haspopup="menu" aria-expanded="false"><x-icon name="dots" class="dots" /></button>
                <div class="mnu-pop" role="menu">
                    <span class="mnu-title">{{ $def['title'] }}</span>
                    <a href="{{ route('modules.export', array_merge([$key], request()->except(['page']))) }}" role="menuitem"><x-icon name="dl" /><span>Download CSV</span></a>
                    <button type="button" data-act="print" role="menuitem"><x-icon name="print" /><span>Print list</span></button>
                    <button type="button" data-act="copy-link" role="menuitem"><x-icon name="ref" /><span>Copy page link</span></button>
                    <button type="button" data-act="refresh" role="menuitem"><x-icon name="lg" /><span>Refresh</span></button>
                    @if ($hasFilters)
                        <div class="sep"></div>
                        <a href="{{ route('modules.index', $key) }}" role="menuitem"><x-icon name="x" /><span>Reset filters</span></a>
                    @endif
                </div>
            </span>
        </div>
    </div>

    <form class="filterbar mod-filterbar" method="GET" action="{{ route('modules.index', $key) }}">
        @if (! empty($def['search']))
            <input class="inp grow" type="search" name="q" value="{{ $search }}" placeholder="Search {{ strtolower($def['title']) }}" aria-label="Search">
        @endif
        @foreach ($def['filters'] ?? [] as $field => $filter)
            @php $options = is_callable($filter['options']) ? $filter['options']() : $filter['options']; @endphp
            <select class="inp" name="{{ $field }}" aria-label="{{ $filter['label'] }}">
                <option value="">{{ $filter['label'] }}: all</option>
                @foreach ($options as $optValue => $optLabel)
                    <option value="{{ $optValue }}" @selected((string) request($field) === (string) $optValue)>{{ $optLabel }}</option>
                @endforeach
            </select>
        @endforeach
        <input type="hidden" name="sort" value="{{ $sort }}">
        <input type="hidden" name="dir" value="{{ $dir }}">
        <div class="filter-actions">
            <button class="bt gh" type="submit">Apply</button>
            @if ($hasFilters)
                <a class="bt gh" href="{{ route('modules.index', $key) }}">Reset</a>
            @endif
            @if ($form)
                <button class="bt" type="button" data-drawer="dr-form"><x-icon name="plus" />{{ $form['title'] }}</button>
            @endif
            @if (isset($def['toolbar_actions']) && is_callable($def['toolbar_actions']))
                {!! ($def['toolbar_actions'])($key) !!}
            @endif
        </div>
    </form>

    <div class="tw" data-table>
        <table>
            <thead>
                <tr>
                    @foreach ($def['columns'] as $col)
                        @php
                            $isSortable = isset($col['field']) && in_array($col['field'], $sortable, true);
                            $nextDir = ($isSortable && $currentSort === $col['field'] && $currentDir === 'asc') ? 'desc' : 'asc';
                        @endphp
                        <th @if ($isSortable) aria-sort="{{ $currentSort === $col['field'] ? ($currentDir === 'asc' ? 'ascending' : 'descending') : 'none' }}" @endif>
                            @if ($isSortable)
                                <a href="{{ route('modules.index', array_merge([$key], request()->except(['page']), ['sort' => $col['field'], 'dir' => $nextDir])) }}" style="color:inherit">
                                    {{ $col['label'] }}
                                    @if ($currentSort === $col['field'])
                                        <x-icon name="cv" class="{{ $currentDir === 'asc' ? 'asc' : '' }}" />
                                    @endif
                                </a>
                            @else
                                {{ $col['label'] }}
                            @endif
                        </th>
                    @endforeach
                    <th class="th-act" style="width:52px"><span class="muted" style="font-size:11px">Actions</span></th>
                </tr>
            </thead>
            <tbody>
                @forelse ($rows as $row)
                    @php
                        $reference = \App\Support\Modules::reference($firstColumn, $row);
                    @endphp
                    <tr data-panel="{{ route('modules.panel', [$key, $row->getKey()]) }}" data-ref="{{ $reference }}">
                        @foreach ($def['columns'] as $ci => $col)
                            @php
                                $type = $col['type'] ?? 'text';
                                $raw = \App\Support\Modules::raw($col, $row);
                                $first = $ci === 0;
                            @endphp
                            <td>
                                @if ($first && ! empty($def['detail']))
                                    <a href="{{ route('modules.show', [$key, $row->getKey()]) }}">
                                        @if ($type === 'avatar' && is_array($raw))
                                            <span class="av-cell"><x-avatar :url="$raw['url'] ?? null" :name="$raw['name'] ?? ''" :initials="$raw['initials'] ?? null" size="sm" /><b>{{ $raw['name'] ?? '—' }}</b></span>
                                        @else
                                            <b>{{ $raw }}</b>
                                        @endif
                                    </a>
                                @elseif ($type === 'avatar' && is_array($raw))
                                    <span class="av-cell"><x-avatar :url="$raw['url'] ?? null" :name="$raw['name'] ?? ''" :initials="$raw['initials'] ?? null" size="sm" /><b>{{ $raw['name'] ?? '—' }}</b></span>
                                @elseif ($type === 'pill')
                                    <x-pill :status="is_scalar($raw) ? $raw : null" />
                                @elseif ($first || $type === 'strong')
                                    <b>{{ \App\Support\Modules::value($col, $row) }}</b>
                                @else
                                    {{ \App\Support\Modules::value($col, $row) }}
                                @endif
                            </td>
                        @endforeach
                        <td class="tdact">
                            <span class="mnu">
                                <button class="btnicon" type="button" data-menu data-fixed aria-label="Actions for {{ $reference }}" aria-haspopup="menu" aria-expanded="false"><x-icon name="dots" class="dots" /></button>
                                <div class="mnu-pop" role="menu">
                                    <span class="mnu-title">{{ $reference }}</span>
                                    <button type="button" data-act="panel" role="menuitem"><x-icon name="doc" /><span>Open details</span></button>
                                    @if (! empty($def['detail']))
                                        <a href="{{ route('modules.show', [$key, $row->getKey()]) }}" role="menuitem"><x-icon name="ref" /><span>Open full page</span></a>
                                    @endif
                                    @if (isset($def['row_actions']) && is_callable($def['row_actions']))
                                        {!! ($def['row_actions'])($row) !!}
                                    @endif
                                    @include('modules.partials.record-actions', ['record' => $row, 'variant' => 'menu'])
                                    @if (! empty($def['editable']) && $canManage($managePerm('editable')))
                                        <a href="{{ route('modules.edit', [$key, $row->getKey()]) }}" role="menuitem"><x-icon name="set" /><span>Edit</span></a>
                                    @endif
                                    @if (! empty($def['deletable']) && $canManage($managePerm('deletable')))
                                        <form method="POST" action="{{ route('modules.destroy', [$key, $row->getKey()]) }}" data-confirm="Delete this record? This cannot be undone.">@csrf @method('DELETE')
                                            <button type="submit" role="menuitem" class="rd"><x-icon name="x" /><span>Delete</span></button>
                                        </form>
                                    @endif
                                    <button type="button" data-act="copy-ref" role="menuitem"><x-icon name="copy" /><span>Copy reference</span></button>
                                    <div class="sep"></div>
                                    <button type="button" data-act="print" role="menuitem"><x-icon name="print" /><span>Print record</span></button>
                                </div>
                            </span>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="{{ count($def['columns']) + 1 }}">
                            <div class="empty" data-empty>
                                <x-icon name="doc" />
                                <p>{{ $hasFilters ? 'No records match the current filters.' : 'No records found.' }}</p>
                                @if ($hasFilters)
                                    <a class="bt gh sm" href="{{ route('modules.index', $key) }}">Clear filters</a>
                                @endif
                            </div>
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    <x-paginator :paginator="$rows" />
</div>

@if ($form)
    <x-drawer id="dr-form" :title="$form['title']">
        @if ($errors->has('form'))
            <div class="alert er">{{ $errors->first('form') }}</div>
        @endif

        <form method="POST" action="{{ route('modules.store', $key) }}" data-guard>
            @csrf
            @include('modules.partials.fields', ['fields' => $form['fields']])
            <button class="bt" type="submit" style="width:100%;justify-content:center;margin-top:8px">Save</button>
        </form>
    </x-drawer>
@endif

@foreach ($rows as $row)
    @include('modules.partials.action-drawers', ['record' => $row])
@endforeach
@endsection
