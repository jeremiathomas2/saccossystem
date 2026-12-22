@extends('layouts.app')

@section('content')
<div class="g">
    <div class="c s3 h">
        <div class="lb">Open alerts</div>
        <div class="k">{{ number_format($openAlerts) }}</div>
    </div>
    <div class="c s3">
        <div class="lb">Under investigation</div>
        <div class="k">{{ number_format($investigating) }}</div>
    </div>
    <div class="c s3">
        <div class="lb">Reported</div>
        <div class="k">{{ number_format($reported) }}</div>
    </div>
    <div class="c s3">
        <div class="lb">Value under review</div>
        <div class="k">{{ money_short($totalValue) }}</div>
    </div>

    <div class="c s6">
        <h3>Suspicious activity by type</h3>
        <div class="tw" data-table>
            <table>
                <thead><tr><th>Type</th><th>Cases</th><th>Value</th></tr></thead>
                <tbody>
                    @forelse ($suspicious as $row)
                        <tr>
                            <td><b>{{ $row->type }}</b></td>
                            <td>{{ number_format($row->total) }}</td>
                            <td>{{ money_short($row->amount) }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="3"><div class="empty"><p>No suspicious activity recorded.</p></div></td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <div class="c s6">
        <h3>High-value cash transactions <span class="more">≥ {{ money_short(10000000) }}</span></h3>
        <div class="tw" data-table>
            <table>
                <thead><tr><th>Reference</th><th>Type</th><th>Amount</th><th>Date</th></tr></thead>
                <tbody>
                    @forelse ($highValue as $transaction)
                        <tr>
                            <td><b>{{ $transaction->reference }}</b></td>
                            <td>{{ ucfirst(str_replace('_', ' ', $transaction->type)) }}</td>
                            <td>{{ money_short($transaction->amount) }}</td>
                            <td>{{ $transaction->transacted_at?->format('d M Y H:i') ?? '—' }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="4"><div class="empty"><p>No high-value transactions flagged.</p></div></td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>
@endsection
