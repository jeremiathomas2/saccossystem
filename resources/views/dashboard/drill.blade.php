{{-- Drill-down result rendered inside the slide-in drawer (#dr). No layout. --}}
@php
    $statusColumn = $drill['statusColumn'] ?? null;
    $standalone = $standalone ?? false;
@endphp

<div class="chead" style="margin-bottom:14px">
    <div style="min-width:0">
        <h3 style="font-size:16px;font-weight:800;margin:0">{{ $drill['title'] }}</h3>
        <div class="sub">{{ $drill['scope'] }} · {{ $drill['subtitle'] }}</div>
    </div>
    @unless ($standalone)
        <button class="btnicon" type="button" data-close aria-label="Close panel"><x-icon name="x" /></button>
    @endunless
</div>

@if (! empty($drill['summary']))
    <div class="g" style="margin-bottom:14px">
        @foreach ($drill['summary'] as $metric)
            <div class="c s4" style="padding:12px">
                <div class="lb">{{ $metric['label'] }}</div>
                <div class="k" style="font-size:19px">{{ $metric['value'] }}</div>
            </div>
        @endforeach
    </div>
@endif

@if ($drill['gated'] ?? false)
    <div class="alert wa">Detailed activity records are restricted to oversight roles.</div>
@endif

@if ($drill['empty'] ?? false)
    <div class="empty"><p>No records match this selection.</p></div>
@else
    <div class="tw" data-table>
        <table>
            <thead>
                <tr>
                    @foreach ($drill['columns'] as $column)
                        <th>{{ $column }}</th>
                    @endforeach
                </tr>
            </thead>
            <tbody>
                @foreach ($drill['rows'] as $row)
                    <tr>
                        @foreach ($row as $index => $cell)
                            <td>
                                @if ($statusColumn === $index && filled($cell))
                                    <x-pill :status="$cell" />
                                @else
                                    {{ $cell }}
                                @endif
                            </td>
                        @endforeach
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>

    @if ($drill['capped'] ?? false)
        <p class="sub" style="margin-top:10px">
            Showing the first {{ number_format($drill['shown']) }} of {{ number_format($drill['count']) }} records.
        </p>
    @endif
@endif

<div class="flex wrap" style="gap:8px;margin-top:16px">
    <button class="bt gh" type="button" data-act="print"><x-icon name="print" />Print</button>
    @unless ($standalone)
        <button class="bt gh" type="button" data-close>Close</button>
    @endunless
</div>
