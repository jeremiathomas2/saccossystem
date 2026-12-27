{{--
    Standalone, print-optimised report. Intentionally does not extend the app
    layout so it is free of navigation chrome, charts and interactivity.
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
    header .doc .meta { margin-top: 4px; }
    .summary { display: flex; flex-wrap: wrap; gap: 10px; margin: 16px 0; }
    .summary .m { border: 1px solid #e5e7eb; border-radius: 10px; padding: 8px 14px; min-width: 150px; }
    .summary .m .lb { color: #667085; font-size: 11px; text-transform: uppercase; letter-spacing: .04em; }
    .summary .m .v { font-weight: 800; font-size: 15px; margin-top: 2px; }
    table { width: 100%; border-collapse: collapse; margin-top: 8px; }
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
    }
</style>
</head>
<body>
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
    @foreach ($data['summary'] as $metric)
        <div class="m"><div class="lb">{{ $metric['label'] }}</div><div class="v">{{ $metric['value'] }}</div></div>
    @endforeach
</div>

<table>
    <thead>
        <tr>@foreach ($data['columns'] as $column)<th>{{ $column }}</th>@endforeach</tr>
    </thead>
    <tbody>
        @forelse ($data['rows'] as $row)
            <tr>@foreach ($row as $cell)<td>{{ $cell }}</td>@endforeach</tr>
        @empty
            <tr><td colspan="{{ count($data['columns']) }}">No data available for this report yet.</td></tr>
        @endforelse
    </tbody>
</table>

<footer>
    <span>{{ $institution['short_name'] }} · Confidential — for internal circulation only.</span>
    <span>{{ number_format(count($data['rows'])) }} row(s)</span>
</footer>

<div class="actions">
    <button type="button" onclick="window.print()"><x-icon name="print" />Print this report</button>
</div>
</body>
</html>
