@extends('layouts.app')

@section('content')
@php
    $form = $def['form'] ?? null;
    $sortable = $def['sort'] ?? [];
    $currentSort = $sort;
    $currentDir = $dir;
    $hasFilters = $search !== '' || collect($def['filters'] ?? [])->keys()->contains(fn ($f) => request()->filled($f));
    $firstColumn = $def['columns'][0];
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
                <button class="btnicon" type="button" data-menu aria-label="Module actions for {{ $def['title'] }}" aria-haspopup="true" aria-expanded="false"><x-icon name="dots" class="dots" /></button>
                <div class="mnu-pop" role="menu">
                    <span class="mnu-title">{{ $def['title'] }}</span>
                    <a href="{{ route('modules.export', array_merge([$key], request()->except(['page']))) }}" role="menuitem"><x-icon name="dl" /><span>Download CSV</span></a>
                    <button type="button" data-act="print" role="menuitem"><x-icon name="prt" /><span>Print list</span></button>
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

    <form class="filterbar" method="GET" action="{{ route('modules.index', $key) }}">
        @if (! empty($def['search']))
            <input class="inp grow" type="search" name="q" value="{{ $search }}" placeholder="Search {{ strtolower($def['title']) }}" aria-label="Search">
        @endif
        @foreach ($def['filters'] ?? [] as $field => $filter)
            @php $options = is_callable($filter['options']) ? $filter['options']() : $filter['options']; @endphp
            <select class="inp" name="{{ $field }}" aria-label="{{ $filter['label'] }}" onchange="this.form.submit()">
                <option value="">{{ $filter['label'] }}: all</option>
                @foreach ($options as $optValue => $optLabel)
                    <option value="{{ $optValue }}" @selected((string) request($field) === (string) $optValue)>{{ $optLabel }}</option>
                @endforeach
            </select>
        @endforeach
        <input type="hidden" name="sort" value="{{ $sort }}">
        <input type="hidden" name="dir" value="{{ $dir }}">
        <button class="bt gh" type="submit">Apply</button>
        @if ($hasFilters)
            <a class="bt gh" href="{{ route('modules.index', $key) }}">Reset</a>
        @endif
        @if ($form)
            <button class="bt" type="button" data-drawer="dr-form" style="margin-left:auto">+ {{ $form['title'] }}</button>
        @endif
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
                        <th>
                            @if ($isSortable)
                                <a href="{{ route('modules.index', array_merge([$key], request()->except(['page']), ['sort' => $col['field'], 'dir' => $nextDir])) }}" style="color:inherit">
                                    {{ $col['label'] }}@if ($currentSort === $col['field']) {{ $currentDir === 'asc' ? '▲' : '▼' }}@endif
                                </a>
                            @else
                                {{ $col['label'] }}
                            @endif
                        </th>
                    @endforeach
                    <th style="width:52px"><span class="muted" style="font-size:11px">Actions</span></th>
                </tr>
            </thead>
            <tbody>
                @forelse ($rows as $row)
                    @php
                        $reference = \App\Support\Modules::raw($firstColumn, $row);
                        $reference = is_scalar($reference) ? (string) $reference : '#'.$row->getKey();
                    @endphp
                    <tr data-panel="{{ route('modules.panel', [$key, $row->getKey()]) }}" data-ref="{{ $reference }}" title="Open details">
                        @foreach ($def['columns'] as $ci => $col)
                            @php
                                $type = $col['type'] ?? 'text';
                                $raw = \App\Support\Modules::raw($col, $row);
                                $first = $ci === 0;
                            @endphp
                            <td>
                                @if ($first && ! empty($def['detail']))
                                    <a href="{{ route('modules.show', [$key, $row->getKey()]) }}"><b>{{ $raw }}</b></a>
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
                                <button class="btnicon" type="button" data-menu data-fixed aria-label="Actions for {{ $reference }}" aria-haspopup="true" aria-expanded="false"><x-icon name="dots" class="dots" /></button>
                                <div class="mnu-pop" role="menu">
                                    <span class="mnu-title">{{ $reference }}</span>
                                    <button type="button" data-act="panel" role="menuitem"><x-icon name="doc" /><span>Open details</span></button>
                                    @if (! empty($def['detail']))
                                        <a href="{{ route('modules.show', [$key, $row->getKey()]) }}" role="menuitem"><x-icon name="ref" /><span>Open full page</span></a>
                                    @endif
                                    <button type="button" data-act="copy-ref" role="menuitem"><x-icon name="copy" /><span>Copy reference</span></button>
                                    <div class="sep"></div>
                                    <button type="button" data-act="print" role="menuitem"><x-icon name="prt" /><span>Print record</span></button>
                                </div>
                            </span>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="{{ count($def['columns']) + 1 }}"><div class="empty" data-empty><p>No records found.</p></div></td></tr>
                @endforelse
            </tbody>
        </table>
    </div>

    @if ($rows->hasPages())
        <div class="pager">
            <nav aria-label="Pagination">
                @if ($rows->onFirstPage())
                    <span>‹</span>
                @else
                    <a href="{{ $rows->previousPageUrl() }}" rel="prev">‹</a>
                @endif
                @foreach ($rows->getUrlRange(max(1, $rows->currentPage() - 2), min($rows->lastPage(), $rows->currentPage() + 2)) as $page => $url)
                    @if ($page === $rows->currentPage())
                        <span class="active"><span>{{ $page }}</span></span>
                    @else
                        <a href="{{ $url }}">{{ $page }}</a>
                    @endif
                @endforeach
                @if ($rows->hasMorePages())
                    <a href="{{ $rows->nextPageUrl() }}" rel="next">›</a>
                @else
                    <span>›</span>
                @endif
                <span class="muted" style="border:0">{{ number_format($rows->firstItem() ?? 0) }}–{{ number_format($rows->lastItem() ?? 0) }} of {{ number_format($rows->total()) }}</span>
            </nav>
        </div>
    @endif
</div>

@if ($form)
    <x-drawer id="dr-form" :title="$form['title']">
        @if ($errors->has('form'))
            <div class="alert er">{{ $errors->first('form') }}</div>
        @endif

        <form method="POST" action="{{ route('modules.store', $key) }}" data-guard>
            @csrf
            <div class="grid2">
                @foreach ($form['fields'] as $field)
                    @php
                        $ftype = $field['type'] ?? 'text';
                        $wide = in_array($ftype, ['textarea'], true);
                    @endphp
                    <div class="field" @if ($wide) style="grid-column:1/-1" @endif>
                        <label for="f-{{ $field['name'] }}">{{ $field['label'] }}@if (! empty($field['required'])) <span class="req">*</span>@endif</label>
                        @if ($ftype === 'select')
                            @php $options = is_callable($field['options'] ?? null) ? ($field['options'])() : ($field['options'] ?? []); @endphp
                            <select class="inp" id="f-{{ $field['name'] }}" name="{{ $field['name'] }}" @if (! empty($field['required'])) required @endif>
                                <option value="">— select —</option>
                                @foreach ($options as $optValue => $optLabel)
                                    <option value="{{ $optValue }}" @selected((string) old($field['name'], $field['default'] ?? '') === (string) $optValue)>{{ $optLabel }}</option>
                                @endforeach
                            </select>
                        @elseif ($ftype === 'textarea')
                            <textarea class="inp" id="f-{{ $field['name'] }}" name="{{ $field['name'] }}" rows="3" @if (! empty($field['required'])) required @endif>{{ old($field['name']) }}</textarea>
                        @else
                            <input class="inp" id="f-{{ $field['name'] }}" type="{{ $ftype === 'number' ? 'number' : ($ftype === 'email' ? 'email' : ($ftype === 'date' ? 'date' : 'text')) }}"
                                name="{{ $field['name'] }}" value="{{ old($field['name'], $field['default'] ?? '') }}" @if ($ftype === 'number') step="any" @endif @if (! empty($field['required'])) required @endif>
                        @endif
                        @error($field['name'])<div class="err">{{ $message }}</div>@enderror
                    </div>
                @endforeach
            </div>
            <button class="bt" type="submit" style="width:100%;justify-content:center;margin-top:8px">Save</button>
        </form>
    </x-drawer>
@endif
@endsection
