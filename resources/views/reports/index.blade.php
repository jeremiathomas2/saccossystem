@extends('layouts.app')

@section('content')
<div class="c s12">
    <div class="filterbar">
        @foreach ($reports as $key => $label)
            <a class="bt {{ $key === $current ? '' : 'gh' }}" href="{{ route('reports.index', ['report' => $key]) }}">{{ $label }}</a>
        @endforeach
        <div class="filter-actions">
            <a class="bt gh" href="{{ route('reports.print', ['report' => $current]) }}" target="_blank" rel="noopener"><x-icon name="print" />Print</a>
            <a class="bt gh" href="{{ route('reports.export', ['report' => $current]) }}">Export CSV</a>
        </div>
    </div>
</div>

<div class="g" style="margin-top:14px">
    @foreach ($data['summary'] as $metric)
        <x-kpi :label="$metric['label']" :value="$metric['value']" :highlight="$loop->first" />
    @endforeach
</div>

<div class="c s12" style="margin-top:14px">
    <h3>{{ $reports[$current] }} <span class="more">{{ number_format(count($data['rows'])) }} row(s)</span></h3>
    <x-table :columns="$data['columns']" :rows="$data['rows']" empty="No data available for this report yet." />
</div>
@endsection
