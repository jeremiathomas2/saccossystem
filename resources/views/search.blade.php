@extends('layouts.app')

@section('content')
<div class="c s12">
    <form class="filterbar" method="GET" action="{{ route('search') }}">
        <input class="inp grow" type="search" name="q" value="{{ $query }}" placeholder="Search members, loans, savings accounts and the audit trail" aria-label="Search" autofocus>
        <button class="bt" type="submit">Search</button>
    </form>
</div>

@if ($query !== '')
    <div class="g" style="margin-top:14px">
        @forelse ($groups as $group)
            <div class="c s6">
                <h3>{{ $group['title'] }} <span class="more">{{ $group['items']->count() }} result(s)</span></h3>
                @forelse ($group['items'] as $item)
                    <a class="row" href="{{ route($group['route'], array_merge($group['route_params'], ['q' => $query])) }}">
                        <div><b>{{ $item['label'] }}</b><div class="lb">{{ $item['meta'] }}</div></div>
                        <div class="r"><span class="pill p-in">open</span></div>
                    </a>
                @empty
                    <div class="empty"><p>No matches in {{ strtolower($group['title']) }}.</p></div>
                @endforelse
            </div>
        @empty
            <div class="c s12"><div class="empty"><p>Nothing matched “{{ $query }}”.</p></div></div>
        @endforelse
    </div>
@else
    <div class="c s12" style="margin-top:14px">
        <div class="empty"><p>Type a search term above to look across members, loans, savings accounts and the audit trail.</p></div>
    </div>
@endif
@endsection
