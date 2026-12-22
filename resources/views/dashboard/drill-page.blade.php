@extends('layouts.app')

{{-- Standalone rendering of a drill-down result. The drawer loads the
     dashboard.drill fragment instead; this page is used when the drill URL is
     opened directly (or when the drawer is unavailable). --}}

@section('content')
<div class="filterbar">
    <a class="bt gh" href="{{ route('dashboard') }}">‹ Back to dashboard</a>
    <span class="sub">{{ $drill['scope'] }}</span>
</div>

<div class="g">
    <div class="c s12">
        @include('dashboard.drill', ['drill' => $drill, 'standalone' => true])
    </div>
</div>
@endsection
