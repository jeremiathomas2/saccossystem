{{--
    Print-optimised analytics summary. Deliberately does not extend the app
    layout so it is free of navigation chrome and charts render as tables.
--}}
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<title>{{ $title }} · {{ $institution['short_name'] }}</title>
<meta name="viewport" content="width=device-width, initial-scale=1">
<style>
    * { box-sizing: border-box; }
    body { font: 13px/1.45 'Google Sans', system-ui, -apple-system, sans-serif; color: #101828; margin: 0; padding: 28px; background: #fff; }
    header { display: flex; justify-content: space-between; align-items: flex-start; gap: 16px; border-bottom: 2px solid #101828; padding-bottom: 12px; }
    header h1 { font-size: 18px; margin: 0 0 2px; }
    header .meta { color: #667085; font-size: 12px; }
    header .doc { text-align: right; }
    header .doc b { font-size: 15px; display: block; }
    .summary { display: flex; flex-wrap: wrap; gap: 10px; margin: 16px 0; }
    .summary .m { border: 1px solid #e5e7eb; border-radius: 10px; padding: 8px 14px; min-width: 150px; }
    .summary .m .lb { color: #667085; font-size: 11px; text-transform: uppercase; letter-spacing: .04em; }
    .summary .m .v { font-weight: 800; font-size: 15px; margin-top: 2px; }
    h2 { font-size: 13px; text-transform: uppercase; letter-spacing: .05em; color: #475467; margin: 22px 0 4px; }
    table { width: 100%; border-collapse: collapse; margin-top: 6px; }
    th, td { text-align: left; padding: 7px 9px; border-bottom: 1px solid #e5e7eb; }
    th { background: #f2f4f9; font-size: 11.5px; text-transform: uppercase; letter-spacing: .03em; color: #475467; }
    td:first-child { font-weight: 700; }
    footer { margin-top: 22px; padding-top: 10px; border-top: 1px solid #e5e7eb; color: #667085; font-size: 11px; display: flex; justify-content: space-between; }
    .actions { margin-top: 18px; }
    .actions button { background: #001ced; color: #fff; border: 0; border-radius: 99px; padding: 9px 18px; font-weight: 700; cursor: pointer; display: inline-flex; align-items: center; gap: 7px; }
    .actions button svg { width: 16px; height: 16px; fill: none; stroke: currentColor; stroke-width: 1.8; stroke-linecap: round; stroke-linejoin: round; }
    @media print {
        body { padding: 0; }
        .actions { display: none; }
        thead { display: table-header-group; }
        tr { page-break-inside: avoid; }
        h2 { page-break-after: avoid; }
    }
</style>
</head>
<body>
@php
    $meta = $data['meta'];
    $money = fn ($v) => money_short((float) $v);
@endphp
<header>
    <div>
        <h1>{{ $institution['name'] }}</h1>
        <div class="meta">{{ $institution['address'] }}, {{ $institution['district'] }}, {{ $institution['region'] }}</div>
        <div class="meta">Reg. {{ $institution['registration_no'] }} · TIN {{ $institution['tin'] }} · {{ $institution['phone'] }}</div>
    </div>
    <div class="doc">
        <b>{{ $title }}</b>
        <div class="meta">Generated {{ $generatedAt->format('d M Y H:i') }}</div>
        <div class="meta">Currency: {{ config('saccos.currency') }}</div>
    </div>
</header>

<div class="summary">
    <div class="m"><div class="lb">Reporting period</div><div class="v">{{ $meta['periodLabel'] }}</div></div>
    <div class="m"><div class="lb">Range</div><div class="v">{{ $meta['range'] }}</div></div>
    <div class="m"><div class="lb">Comparison</div><div class="v">{{ $meta['compare'] ? $meta['previousRange'] : 'Not enabled' }}</div></div>
    <div class="m"><div class="lb">Granularity</div><div class="v">{{ $meta['granularityLabel'] }}</div></div>
    <div class="m"><div class="lb">Branch scope</div><div class="v">{{ $meta['branchScoped'] ? 'Own branch' : 'All branches' }}</div></div>
</div>

<h2>KPI overview</h2>
<table>
    <thead><tr><th>Metric</th><th>Current</th><th>Previous</th><th>Change</th><th>Trend</th></tr></thead>
    <tbody>
    @foreach ($data['kpis'] as $kpi)
        <tr>
            <td>{{ $kpi['label'] }}</td>
            <td>{{ $kpi['display'] }}</td>
            <td>{{ $meta['compare'] ? $kpi['previousDisplay'] : '—' }}</td>
            <td>{{ $kpi['change'] !== '' ? $kpi['change'] : '—' }}</td>
            <td>{{ $kpi['direction'] }}</td>
        </tr>
    @endforeach
    </tbody>
</table>

@foreach ($data['charts'] as $chart)
    <h2>{{ $chart['title'] }}</h2>
    @if (! empty($chart['values']))
        <table>
            <thead><tr><th>Segment</th><th>Value</th></tr></thead>
            <tbody>
            @foreach ($chart['labels'] as $i => $label)
                <tr>
                    <td>{{ $label }}</td>
                    <td>{{ ($chart['format'] ?? 'number') === 'money' ? $money($chart['values'][$i] ?? 0) : number_format((float) ($chart['values'][$i] ?? 0)) }}</td>
                </tr>
            @endforeach
            </tbody>
        </table>
    @elseif (! empty($chart['series']))
        <table>
            <thead>
                <tr>
                    <th>Period</th>
                    @foreach ($chart['series'] as $series)<th>{{ $series['name'] }}</th>@endforeach
                </tr>
            </thead>
            <tbody>
            @foreach ($chart['labels'] as $i => $label)
                <tr>
                    <td>{{ $label }}</td>
                    @foreach ($chart['series'] as $series)
                        <td>{{ ($series['format'] ?? 'number') === 'money' ? $money($series['data'][$i] ?? 0) : number_format((float) ($series['data'][$i] ?? 0)) }}</td>
                    @endforeach
                </tr>
            @endforeach
            </tbody>
        </table>
    @else
        <p class="meta">No data available for the selected period.</p>
    @endif
@endforeach

<h2>Comparative analysis</h2>
<table>
    <thead><tr><th>Metric</th><th>Current period</th><th>Previous period</th><th>Change</th><th>Trend</th></tr></thead>
    <tbody>
    @foreach ($data['comparison']['rows'] as $row)
        <tr>
            <td>{{ $row['label'] }}</td>
            <td>{{ $row['currentDisplay'] }}</td>
            <td>{{ $row['previousDisplay'] }}</td>
            <td>{{ $row['change'] }}</td>
            <td>{{ $row['direction'] }}</td>
        </tr>
    @endforeach
    </tbody>
</table>

<h2>Activity insights</h2>
@if ($data['activity']['gated'])
    <p class="meta">Detailed activity analytics are restricted to oversight roles.</p>
@else
    <table>
        <thead><tr><th>Period</th><th>Activities</th></tr></thead>
        <tbody>
        @foreach ($data['activity']['chart']['labels'] as $i => $label)
            <tr>
                <td>{{ $label }}</td>
                <td>{{ number_format((float) ($data['activity']['chart']['series'][0]['data'][$i] ?? 0)) }}</td>
            </tr>
        @endforeach
        </tbody>
    </table>
@endif

<h2>Detailed analytics</h2>
<table>
    <thead><tr>@foreach ($data['detail']['columns'] as $column)<th>{{ $column }}</th>@endforeach</tr></thead>
    <tbody>
    @foreach ($data['detail']['rows'] as $row)
        <tr>
            <td>{{ $row['label'] }}</td>
            <td>{{ number_format($row['total']) }}</td>
            <td>{{ number_format($row['completed']) }}</td>
            <td>{{ number_format($row['pending']) }}</td>
            <td>{{ number_format($row['failed']) }}</td>
            <td>{{ $row['share'] }}%</td>
            <td>{{ $row['completion'] }}%</td>
            <td>{{ $row['growth'] }}</td>
        </tr>
    @endforeach
    </tbody>
</table>

<footer>
    <span>{{ $institution['short_name'] }} · Confidential — for internal circulation only.</span>
    <span>Filters — product: {{ $meta['filters']['category'] }} · status: {{ $meta['filters']['status'] }} · branch: {{ $meta['filters']['branch'] }}</span>
</footer>

<div class="actions">
    <button type="button" onclick="window.print()"><x-icon name="print" />Print this summary</button>
</div>
</body>
</html>
