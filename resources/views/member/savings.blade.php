@extends('layouts.app')

@section('content')
@php
    $totalBalance = $accounts->sum('balance');
    $totalAvailable = $accounts->sum('available_balance');
    $totalAccrued = $accounts->sum('interest_accrued');
    $totalProjected = collect($projections ?? [])->sum('projected');
    $weightedRate = $totalBalance > 0
        ? $accounts->sum(fn ($a) => (float) $a->balance * (float) ($a->product?->interest_rate ?? 0)) / $totalBalance
        : 0;
@endphp

<div class="chead" style="margin-bottom:12px">
    <div>
        <h3 style="margin-bottom:2px">My savings</h3>
        <div class="sub">Open new accounts and track interest earnings</div>
    </div>
    <button class="bt sm" type="button" data-drawer="dr-sav-new"><x-icon name="plus" />New savings account</button>
</div>

<div class="g">
    <x-kpi label="Total savings" :value="money($totalBalance)" :highlight="true" :hint="$accounts->count().' account'.($accounts->count() === 1 ? '' : 's')" />
    <x-kpi label="Available to withdraw" :value="money($totalAvailable)" />
    <x-kpi label="Interest accrued" :value="money($totalAccrued)" hint="Posted to date" />
    <x-kpi label="Est. interest to date" :value="money($totalProjected)" :hint="'Avg rate '.number_format($weightedRate, 2).'% p.a.'" />
</div>

<div class="g" style="margin-top:14px">
    @forelse ($accounts as $account)
        @php $proj = $projections[$account->id] ?? null; @endphp
        <div class="c s6 sav-acct">
            <div class="chead">
                <div style="min-width:0">
                    <h3 style="margin-bottom:2px">{{ $account->account_no }}</h3>
                    <div class="sub">{{ $account->product?->name ?? 'Savings account' }}</div>
                </div>
                <div class="flex" style="gap:6px">
                    @if (($account->product?->interest_rate ?? 0) > 0)
                        <span class="pill p-ok">{{ number_format((float) $account->product->interest_rate, 2) }}% p.a.</span>
                    @endif
                    <x-pill :status="$account->status" />
                </div>
            </div>

            <div class="sav-bal">{{ money($account->balance) }}</div>
            <div class="sub" style="margin-bottom:12px">Available {{ money($account->available_balance) }}</div>

            <div class="sav-ints">
                <div class="sav-int">
                    <span>Interest method</span>
                    <b>{{ str($account->product?->interest_method ?? 'simple')->headline() }}</b>
                </div>
                <div class="sav-int">
                    <span>Accrued interest</span>
                    <b>{{ money($account->interest_accrued) }}</b>
                </div>
                <div class="sav-int">
                    <span>Est. interest to date
                        @if (($proj['days'] ?? 0) > 0)
                            <small class="muted">· {{ number_format($proj['days']) }} day{{ $proj['days'] === 1 ? '' : 's' }} accruing</small>
                        @endif
                    </span>
                    <b class="sav-gain">{{ money($proj['projected'] ?? 0) }}</b>
                </div>
            </div>

            <div class="sav-meta">
                <span>Opened {{ $account->opened_on?->format('d M Y') ?? '—' }}</span>
                @if ($account->maturity_on)
                    <span>Matures {{ $account->maturity_on->format('d M Y') }}</span>
                @endif
            </div>

            <div class="flex" style="gap:8px;margin-top:10px">
                <button class="bt gh sm" type="button" data-drawer="dr-sav-tx" data-account="{{ $account->id }}"><x-icon name="plus" />Top up</button>
                <button class="bt gh sm" type="button" data-drawer="dr-sav-tx" data-account="{{ $account->id }}" data-type="withdrawal"><x-icon name="out" />Withdraw</button>
            </div>
        </div>
    @empty
        <div class="c s12">
            <div class="empty">
                <p>No savings accounts yet.</p>
                <p class="sub">Your accounts will appear here once opened by the branch.</p>
            </div>
        </div>
    @endforelse
</div>

@if ($accounts->isNotEmpty())
    <div class="g" style="margin-top:14px">
        <div class="c s8">
            <div class="chead">
                <div>
                    <h3 style="margin-bottom:0">{{ $charts['balance']['title'] }}</h3>
                    <div class="sub">{{ $charts['balance']['subtitle'] }}</div>
                </div>
            </div>
            <div class="an-chart" data-chart="{{ json_encode($charts['balance']) }}"></div>
        </div>

        <div class="c s4">
            <div class="chead">
                <div>
                    <h3 style="margin-bottom:0">{{ $charts['types']['title'] }}</h3>
                    <div class="sub">{{ $charts['types']['subtitle'] }}</div>
                </div>
            </div>
            <div class="an-chart" data-chart="{{ json_encode($charts['types']) }}"></div>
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
            <div class="sub">Latest {{ $transactions->count() }} posted transactions</div>
        </div>
    </div>

    <form class="filterbar" method="GET" action="{{ route('member.savings') }}">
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
            <a class="bt gh sm" href="{{ route('member.savings') }}">Reset</a>
        @endif
    </form>

    <div class="tw">
        <table>
            <thead><tr><th>Reference</th><th>Account</th><th>Type</th><th class="num">Amount</th><th class="num">Balance after</th><th>Channel</th><th>Date</th></tr></thead>
            <tbody>
                @forelse ($transactions as $tx)
                    <tr>
                        <td><b>{{ $tx->reference ?? '—' }}</b>@if ($tx->narration)<br><small class="muted">{{ $tx->narration }}</small>@endif</td>
                        <td>{{ $tx->account?->account_no ?? '—' }}</td>
                        <td><x-pill :status="$tx->type" /></td>
                        <td class="num">{{ money($tx->amount) }}</td>
                        <td class="num">{{ money($tx->balance_after) }}</td>
                        <td>{{ str($tx->channel ?? '—')->headline() }}</td>
                        <td>{{ $tx->value_date?->format('d M Y') }}</td>
                    </tr>
                @empty
                    <tr><td colspan="7"><div class="empty"><p>No transactions match the selected filters.</p></div></td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>

<x-drawer id="dr-sav-new" title="Open a savings account">
    <form method="POST" action="{{ route('member.savings.accounts.store') }}" data-guard>
        @csrf
        <div class="field" style="margin-bottom:10px">
            <label for="sav-product">Savings product <span class="req">*</span></label>
            <select class="inp" id="sav-product" name="savings_product_id" required>
                <option value="">Choose a product…</option>
                @foreach ($savingsProducts as $product)
                    <option value="{{ $product->id }}" @selected((string) old('savings_product_id') === (string) $product->id)>
                        {{ $product->name }} — {{ number_format((float) $product->interest_rate, 2) }}% p.a.{{ (float) $product->min_deposit > 0 ? ' · min deposit '.money($product->min_deposit) : '' }}
                    </option>
                @endforeach
            </select>
            @error('savings_product_id')<div class="err">{{ $message }}</div>@enderror
            @error('form')<div class="err">{{ $message }}</div>@enderror
        </div>
        <div class="field" style="margin-bottom:14px">
            <label for="sav-deposit">Opening deposit (TZS)</label>
            <input class="inp" id="sav-deposit" name="opening_deposit" type="number" min="0" step="0.01" value="{{ old('opening_deposit') }}" placeholder="Optional">
            @error('opening_deposit')<div class="err">{{ $message }}</div>@enderror
            <small class="muted">Leave blank to open the account with a zero balance. Deposits below the product minimum are rejected.</small>
        </div>
        <button class="bt" type="submit" style="width:100%">Open account</button>
    </form>
</x-drawer>

<x-drawer id="dr-sav-tx" title="Savings transaction">
    <form method="POST" action="{{ route('member.savings.transactions.store') }}" data-guard>
        @csrf
        <div class="field" style="margin-bottom:10px">
            <label for="savtx-account">Savings account <span class="req">*</span></label>
            <select class="inp" id="savtx-account" name="savings_account_id" required>
                @foreach ($accounts as $account)
                    <option value="{{ $account->id }}" @selected((string) old('savings_account_id') === (string) $account->id)>
                        {{ $account->account_no }} — available {{ money($account->available_balance) }}
                    </option>
                @endforeach
            </select>
            @error('savings_account_id')<div class="err">{{ $message }}</div>@enderror
        </div>
        <div class="field" style="margin-bottom:10px">
            <label>Transaction type <span class="req">*</span></label>
            <div class="flex" style="gap:14px;padding-top:6px">
                <label class="flex" style="gap:6px;font-size:13px;font-weight:600;color:var(--mu)">
                    <input type="radio" name="type" value="deposit" @checked(old('type', 'deposit') === 'deposit')>
                    Top up (deposit)
                </label>
                <label class="flex" style="gap:6px;font-size:13px;font-weight:600;color:var(--mu)">
                    <input type="radio" name="type" value="withdrawal" @checked(old('type') === 'withdrawal')>
                    Withdraw
                </label>
            </div>
            @error('type')<div class="err">{{ $message }}</div>@enderror
        </div>
        <div class="field" style="margin-bottom:10px">
            <label for="savtx-amount">Amount (TZS) <span class="req">*</span></label>
            <input class="inp" id="savtx-amount" name="amount" type="number" min="0.01" step="0.01" value="{{ old('amount') }}" required>
            @error('amount')<div class="err">{{ $message }}</div>@enderror
        </div>
        <div class="field" style="margin-bottom:14px">
            <label for="savtx-narration">Narration</label>
            <input class="inp" id="savtx-narration" name="narration" type="text" maxlength="255" value="{{ old('narration') }}" placeholder="Optional note">
            @error('narration')<div class="err">{{ $message }}</div>@enderror
        </div>
        @error('form')<div class="err" style="margin-bottom:10px">{{ $message }}</div>@enderror
        <button class="bt" type="submit" style="width:100%">Post transaction</button>
    </form>
</x-drawer>

@push('scripts')
<script>
    (() => {
        document.querySelectorAll('[data-drawer="dr-sav-tx"]').forEach((btn) => {
            btn.addEventListener('click', () => {
                const account = btn.dataset.account;
                const type = btn.dataset.type;
                if (account) {
                    const select = document.getElementById('savtx-account');
                    if (select) select.value = account;
                }
                if (type) {
                    const radio = document.querySelector('input[name="type"][value="' + type + '"]');
                    if (radio) radio.checked = true;
                }
            });
        });
    })();
</script>
@endpush
@endsection
