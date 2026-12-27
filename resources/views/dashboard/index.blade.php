@extends('layouts.app')

@section('content')
@php
    $colors = ['var(--pr)', 'var(--ok)', 'var(--wa)', '#7a5cff'];
    $chart = $dash['chart'] ?? null;
@endphp

<div class="g">
    @foreach ($dash['kpis'] ?? [] as $kpi)
        <x-kpi :label="$kpi['label']" :value="$kpi['value']" :hint="$kpi['hint'] ?? null" :highlight="! empty($kpi['highlight'])" />
    @endforeach
</div>

@if (! empty($chart) || ! empty($dash['bars']))
<div class="g" style="margin-top:14px">
    @if (! empty($chart) && ! empty($chart['labels']))
        @php
            $W = 640; $H = 210; $p = 30;
            $allValues = collect($chart['series'])->flatMap(fn ($s) => $s['data'])->all();
            $max = max(1, (float) (max($allValues) ?: 1)) * 1.15;
            $count = max(count($chart['labels']), 2);
            $px = fn ($i) => $p + $i * ($W - 2 * $p) / ($count - 1);
            $py = fn ($v) => $H - $p - ($v / $max) * ($H - 2 * $p);
        @endphp
        <div class="c s8">
            <h3>{{ $chart['title'] ?? 'Trend — last six months' }}</h3>
            <svg class="chart" viewBox="0 0 {{ $W }} {{ $H }}" preserveAspectRatio="none" role="img" aria-label="Trend chart">
                @foreach ([0, 1, 2, 3] as $i)
                    <line x1="{{ $p }}" x2="{{ $W - $p }}" y1="{{ $p + $i * ($H - 2 * $p) / 3 }}" y2="{{ $p + $i * ($H - 2 * $p) / 3 }}" stroke="var(--bd)" />
                @endforeach
                @foreach ($chart['series'] as $si => $series)
                    @php $color = $colors[$si % count($colors)]; @endphp
                    <path class="ln" pathLength="1" fill="none" stroke="{{ $color }}" stroke-width="2.5" stroke-linejoin="round"
                        d="@foreach ($series['data'] as $i => $v){{ ($i ? 'L' : 'M').$px($i).' '.$py((float) $v) }} @endforeach" />
                    @foreach ($series['data'] as $i => $v)
                        <circle cx="{{ $px($i) }}" cy="{{ $py((float) $v) }}" r="3.5" fill="var(--card)" stroke="{{ $color }}" stroke-width="2">
                            <title>{{ $chart['labels'][$i] }}: {{ $series['name'] }} {{ number_format((float) $v, 2) }}</title>
                        </circle>
                    @endforeach
                @endforeach
                @foreach ($chart['labels'] as $i => $label)
                    <text x="{{ $px($i) }}" y="{{ $H - 6 }}" text-anchor="middle">{{ $label }}</text>
                @endforeach
            </svg>
            <div class="tabs" style="margin-top:8px">
                @foreach ($chart['series'] as $si => $series)
                    <span style="padding:4px 12px;font-size:12.5px;font-weight:600;display:inline-flex;align-items:center;gap:6px">
                        <i style="width:9px;height:9px;border-radius:3px;background:{{ $colors[$si % count($colors)] }};flex:none"></i>{{ $series['name'] }}
                    </span>
                @endforeach
            </div>
        </div>
    @endif

    @if (! empty($dash['bars']))
        <div class="c {{ ! empty($chart) ? 's4' : 's12' }}">
            <h3>{{ $dash['bars_title'] ?? 'Breakdown' }}</h3>
            @foreach ($dash['bars'] as $bar)
                <div style="margin-bottom:12px">
                    <div style="display:flex;justify-content:space-between;gap:8px;font-size:13px"><span>{{ $bar['label'] }}</span><b>{{ $bar['value'] }}</b></div>
                    <div class="bar"><i style="width:{{ max(2, (int) ($bar['pct'] ?? 0)) }}%"></i></div>
                </div>
            @endforeach
        </div>
    @endif
</div>
@endif

@include('dashboard.analytics', ['analytics' => $analytics ?? []])
@endsection
