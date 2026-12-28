@extends('layouts.app')

@section('content')
@php
    $totalCapital = $accounts->sum('balance');
    $totalShares = (float) $accounts->sum('shares');
    $estDividends = $accounts->sum(fn ($a) => (float) $a->balance * (float) ($a->product?->dividend_rate ?? 0) / 100);
@endphp

<div class="chead" style="margin-bottom:12px">
    <div>
        <h3 style="margin-bottom:2px">My shares</h3>
        <div class="sub">Share capital, dividend earnings and transactions</div>
    </div>
    <button class="bt sm" type="button" data-drawer="dr-shr-buy"><x-icon name="plus" />Buy shares</button>
</div>

<div class="g">
    <x-kpi label="Share capital" :value="money($totalCapital)" :highlight="true" :hint="$accounts->count().' account'.($accounts->count() === 1 ? '' : 's')" />
    <x-kpi label="Shares held" :value="number_format($totalShares)" />
    <x-kpi label="Est. annual dividends" :value="money($estDividends)" hint="At current dividend rates" />
    <x-kpi label="Transactions" :value="$transactions->count()" />
</div>

<div class="g" style="margin-top:14px">
    @forelse ($accounts as $account)
        @php
            $product = $account->product;
            $dividend = (float) $account->balance * (float) ($product?->dividend_rate ?? 0) / 100;
            $sharePct = $totalCapital > 0 ? ((float) $account->balance / $totalCapital) * 100 : 0;
        @endphp
        <div class="c s6 sav-acct">
            <div class="chead">
                <div style="min-width:0">
                    <h3 style="margin-bottom:2px">{{ $account->account_no }}</h3>
                    <div class="sub">{{ $product?->name ?? 'Share account' }}</div>
                </div>
                <div class="flex" style="gap:6px">
                    @if (($product?->dividend_rate ?? 0) > 0)
                        <span class="pill p-ok">{{ number_format((float) $product->dividend_rate, 2) }}% dividend</span>
                    @endif
                    <x-pill :status="$account->status" />
                </div>
            </div>

            <div class="sav-bal">{{ money($account->balance) }}</div>
            <div class="sub" style="margin-bottom:12px">
                {{ number_format((float) $account->shares) }} shares @if ($product?->share_value > 0) · {{ money($product->share_value) }} per share @endif
            </div>

            <div class="sav-ints">
                <div class="sav-int">
                    <span>Share value</span>
                    <b>{{ $product?->share_value > 0 ? money($product->share_value) : '—' }}</b>
                </div>
                <div class="sav-int">
                    <span>Est. annual dividend</span>
                    <b class="sav-gain">{{ money($dividend) }}</b>
                </div>
                <div class="sav-int">
                    <span>Share of capital</span>
                    <b>{{ number_format($sharePct, 1) }}%</b>
                </div>
            </div>

            <div class="sav-meta">
                <span>Opened {{ $account->opened_on?->format('d M Y') ?? '—' }}</span>
                @if ($product?->min_shares > 0)
                    <span>Min {{ number_format($product->min_shares) }} shares</span>
                @endif
                @if ($product?->max_shares)
                    <span>Max {{ number_format($product->max_shares) }} shares</span>
                @endif
            </div>
        </div>
    @empty
        <div class="c s12">
            <div class="empty">
                <p>No share accounts yet.</p>
                <p class="sub">Buy shares to build your cooperative capital and earn dividends.</p>
            </div>
        </div>
    @endforelse
</div>

@if ($accounts->isNotEmpty())
    <div class="g" style="margin-top:14px">
        <div class="c s8">
            <div class="chead">
                <div>
                    <h3 style="margin-bottom:0">{{ $charts['capital']['title'] }}</h3>
                    <div class="sub">{{ $charts['capital']['subtitle'] }}</div>
                </div>
            </div>
            <div class="an-chart" data-chart="{{ json_encode($charts['capital']) }}"></div>
        </div>

        <div class="c s4">
            <div class="chead">
                <div>
                    <h3 style="margin-bottom:0">{{ $charts['products']['title'] }}</h3>
                    <div class="sub">{{ $charts['products']['subtitle'] }}</div>
                </div>
            </div>
            <div class="an-chart" data-chart="{{ json_encode($charts['products']) }}"></div>
        </div>
    </div>

    <div class="g" style="margin-top:14px">
        <div class="c s12">
            <div class="chead">
                <div>
                    <h3 style="margin-bottom:0">{{ $charts['flow']['title'] }}</h3>
                    <div class="sub">{{ $charts['flow']['subtitle'] }}</div>
                </div>
            </div>
            <div class="an-chart" data-chart="{{ json_encode($charts['flow']) }}"></div>
        </div>
    </div>
@endif

<div class="c s12" style="margin-top:14px">
    <div class="chead">
        <div>
            <h3 style="margin-bottom:0">Transaction history</h3>
            <div class="sub">Latest {{ $transactions->count() }} share transactions</div>
        </div>
    </div>

    <form class="filterbar" method="GET" action="{{ route('member.shares') }}">
        <select class="inp" name="account" aria-label="Filter by account">
            <option value="">All accounts</option>
            @foreach ($accounts as $account)
                <option value="{{ $account->id }}" @selected((string) $accountFilter === (string) $account->id)>{{ $account->account_no }} — {{ $account->product?->name }}</option>
            @endforeach
        </select>
        <select class="inp" name="type" aria-label="Filter by type">
            <option value="">All types</option>
            @foreach ($txTypes as $type)
                <option value="{{ $type }}" @selected($typeFilter === $type)>{{ str($type)->headline() }}</option>
            @endforeach
        </select>
        <button class="bt sm" type="submit"><x-icon name="ref" />Apply</button>
        @if ($accountFilter || $typeFilter)
            <a class="bt gh sm" href="{{ route('member.shares') }}">Reset</a>
        @endif
    </form>

    <div class="tw">
        <table>
            <thead><tr><th>Reference</th><th>Account</th><th>Type</th><th class="num">Shares</th><th class="num">Amount</th><th class="num">Balance after</th><th>Date</th></tr></thead>
            <tbody>
                @forelse ($transactions as $tx)
                    <tr>
                        <td><b>{{ $tx->reference ?? '—' }}</b>@if ($tx->narration)<br><small class="muted">{{ $tx->narration }}</small>@endif</td>
                        <td>{{ $tx->account?->account_no ?? '—' }}</td>
                        <td><x-pill :status="$tx->type" /></td>
                        <td class="num">{{ number_format((float) $tx->shares) }}</td>
                        <td class="num">{{ money($tx->amount) }}</td>
                        <td class="num">{{ money($tx->balance_after) }}</td>
                        <td>{{ $tx->transacted_on?->format('d M Y') }}</td>
                    </tr>
                @empty
                    <tr><td colspan="7"><div class="empty"><p>No transactions match the selected filters.</p></div></td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>

<x-drawer id="dr-shr-buy" title="Buy shares">
    <form method="POST" action="{{ route('member.shares.purchase') }}" data-guard>
        @csrf
        <div class="field" style="margin-bottom:10px">
            <label for="shr-product">Share product <span class="req">*</span></label>
            <select class="inp" id="shr-product" name="share_product_id" required>
                <option value="">Choose a product…</option>
                @foreach ($shareProducts as $product)
                    <option value="{{ $product->id }}" data-price="{{ (float) $product->share_value }}" @selected((string) old('share_product_id') === (string) $product->id)>
                        {{ $product->name }} — {{ money($product->share_value) }} per share{{ (float) $product->dividend_rate > 0 ? ' · '.number_format((float) $product->dividend_rate, 2).'% dividend' : '' }}{{ $product->min_shares > 0 ? ' · min '.number_format($product->min_shares) : '' }}
                    </option>
                @endforeach
            </select>
            @error('share_product_id')<div class="err">{{ $message }}</div>@enderror
            @error('form')<div class="err">{{ $message }}</div>@enderror
        </div>
        <div class="field" style="margin-bottom:10px">
            <label for="shr-shares">Number of shares <span class="req">*</span></label>
            <input class="inp" id="shr-shares" name="shares" type="number" min="1" step="1" value="{{ old('shares') }}" required>
            @error('shares')<div class="err">{{ $message }}</div>@enderror
        </div>
        <div class="sav-int" style="margin-bottom:14px">
            <span>Estimated cost</span>
            <b id="shr-total">—</b>
        </div>
        <button class="bt" type="submit" style="width:100%">Purchase shares</button>
    </form>
</x-drawer>

@push('scripts')
<script>
    (() => {
        const product = document.getElementById('shr-product');
        const shares = document.getElementById('shr-shares');
        const total = document.getElementById('shr-total');
        if (!product || !shares || !total) return;

        const money = (v) => 'TZS ' + Number(v || 0).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
        const update = () => {
            const price = parseFloat(product.selectedOptions[0]?.dataset.price || '0');
            const qty = parseInt(shares.value || '0', 10);
            total.textContent = qty > 0 && price > 0 ? money(qty * price) : '—';
        };
        product.addEventListener('change', update);
        shares.addEventListener('input', update);
        update();
    })();
</script>
@endpush
@endsection
