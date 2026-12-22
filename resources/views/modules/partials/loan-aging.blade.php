@php
    $buckets = [
        'current' => 'Current',
        'par30' => '1 – 30 days',
        'par60' => '31 – 60 days',
        'par90' => '61 – 90 days',
        'par90plus' => 'Over 90 days',
    ];
    $total = max(1, (float) \App\Models\Loan::sum('outstanding_balance'));
@endphp

<div class="c s12">
    <h3>Portfolio at risk <span class="more">outstanding balance by ageing bucket</span></h3>
    @foreach ($buckets as $bucket => $label)
        @php
            $value = (float) \App\Models\Loan::where('par_bucket', $bucket)->sum('outstanding_balance');
        @endphp
        <div style="margin-bottom:12px">
            <div style="display:flex;justify-content:space-between;gap:8px;font-size:13px"><span>{{ $label }}</span><b>{{ money_short($value) }}</b></div>
            <div class="bar"><i style="width:{{ max(2, (int) ($value / $total * 100)) }}%"></i></div>
        </div>
    @endforeach
</div>
