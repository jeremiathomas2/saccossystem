@extends('layouts.app')

@section('content')
@php
    $liveLoans = $loans->whereNotIn('status', ['rejected', 'cancelled']);
    $activeLoans = $loans->whereIn('status', ['active', 'disbursed'])->count();
    $totalBorrowed = $liveLoans->sum(fn ($l) => (float) ($l->approved_amount ?? $l->principal));
    $totalOutstanding = $liveLoans->sum('outstanding_balance');
    $totalInterest = $liveLoans->sum('total_interest');
    $avgProgress = $liveLoans->where('total_repayable', '>', 0)->avg(fn ($l) => $l->progressPercent()) ?? 0;
@endphp

<div class="chead" style="margin-bottom:12px">
    <div>
        <h3 style="margin-bottom:2px">My loans</h3>
        <div class="sub">Applications, balances, progress and repayment schedule</div>
    </div>
    <a class="bt sm" href="{{ route('member.loans.apply') }}"><x-icon name="plus" />Apply for loan</a>
</div>

<div class="g">
    <x-kpi label="Active loans" :value="$activeLoans" :highlight="true" :hint="$loans->count().' application'.($loans->count() === 1 ? '' : 's').' total'" />
    <x-kpi label="Total borrowed" :value="money($totalBorrowed)" />
    <x-kpi label="Outstanding balance" :value="money($totalOutstanding)" />
    <x-kpi label="Est. interest payable" :value="money($totalInterest)" :hint="'Avg repayment '.number_format($avgProgress, 1).'%'.($avgProgress > 0 ? ' complete' : '')" />
</div>

<div class="g" style="margin-top:14px">
    @forelse ($loans as $loan)
        @php
            $principal = (float) ($loan->approved_amount ?? $loan->principal);
            $progress = $loan->progressPercent();
        @endphp
        <div class="c s6 sav-acct">
            <div class="chead">
                <div style="min-width:0">
                    <h3 style="margin-bottom:2px">{{ $loan->loan_no }}</h3>
                    <div class="sub">{{ $loan->product?->name ?? 'Loan' }} · {{ $loan->term_months }} months · {{ str($loan->repayment_frequency)->headline() }}</div>
                </div>
                <div class="flex" style="gap:6px">
                    @if ($loan->interest_rate > 0)
                        <span class="pill p-ok">{{ number_format((float) $loan->interest_rate, 2) }}% p.a.</span>
                    @endif
                    <x-pill :status="$loan->status" />
                </div>
            </div>

            <div class="sav-bal">{{ money($loan->outstanding_balance) }}</div>
            <div class="sub" style="margin-bottom:12px">Outstanding of {{ money($loan->total_repayable > 0 ? $loan->total_repayable : $principal) }} total repayable</div>

            <div class="prog" role="progressbar" aria-valuenow="{{ $progress }}" aria-valuemin="0" aria-valuemax="100" aria-label="Repayment progress">
                <div class="prog-i" style="width:{{ min(100, $progress) }}%"></div>
            </div>
            <div class="sub" style="margin:6px 0 12px">{{ number_format($progress, 1) }}% repaid · {{ money($loan->total_paid) }} paid</div>

            <div class="sav-ints">
                <div class="sav-int">
                    <span>Principal</span>
                    <b>{{ money($principal) }}</b>
                </div>
                <div class="sav-int">
                    <span>Interest</span>
                    <b>{{ money($loan->total_interest) }}</b>
                </div>
                <div class="sav-int">
                    <span>Next due</span>
                    <b>{{ $loan->next_due_on?->format('d M Y') ?? '—' }}</b>
                </div>
            </div>

            <div class="sav-meta">
                <span>Applied {{ $loan->applied_on?->format('d M Y') ?? '—' }}</span>
                @if ($loan->disbursed_on)<span>Disbursed {{ $loan->disbursed_on->format('d M Y') }}</span>@endif
                @if ($loan->maturity_on)<span>Matures {{ $loan->maturity_on->format('d M Y') }}</span>@endif
                @if (($loan->days_in_arrears ?? 0) > 0)
                    <span class="pill p-er">{{ $loan->days_in_arrears }} day{{ $loan->days_in_arrears === 1 ? '' : 's' }} in arrears</span>
                @endif
            </div>

            @if ($loan->rejection_reason)
                <div class="sub" style="margin-top:8px;color:var(--er)">Reason: {{ $loan->rejection_reason }}</div>
            @elseif ($loan->purpose)
                <div class="sub" style="margin-top:8px">Purpose: {{ $loan->purpose }}</div>
            @endif
        </div>
    @empty
        <div class="c s12">
            <div class="empty">
                <p>No loan applications yet.</p>
                <p class="sub">Apply for a loan to get started — applications are assessed by the credit team.</p>
            </div>
        </div>
    @endforelse
</div>

@if ($loans->isNotEmpty())
    <div class="g" style="margin-top:14px">
        <div class="c s8">
            <div class="chead">
                <div>
                    <h3 style="margin-bottom:0">{{ $charts['flow']['title'] }}</h3>
                    <div class="sub">{{ $charts['flow']['subtitle'] }}</div>
                </div>
            </div>
            <div class="an-chart" data-chart="{{ json_encode($charts['flow']) }}"></div>
        </div>

        <div class="c s4">
            <div class="chead">
                <div>
                    <h3 style="margin-bottom:0">{{ $charts['status']['title'] }}</h3>
                    <div class="sub">{{ $charts['status']['subtitle'] }}</div>
                </div>
            </div>
            <div class="an-chart" data-chart="{{ json_encode($charts['status']) }}"></div>
        </div>
    </div>

    <div class="g" style="margin-top:14px">
        <div class="c s12">
            <div class="chead">
                <div>
                    <h3 style="margin-bottom:0">{{ $charts['composition']['title'] }}</h3>
                    <div class="sub">{{ $charts['composition']['subtitle'] }}</div>
                </div>
            </div>
            <div class="an-chart an-chart-sm" data-chart="{{ json_encode($charts['composition']) }}"></div>
        </div>
    </div>
@endif

<div class="g" style="margin-top:14px">
    <div class="c s6">
        <div class="chead"><h3>Upcoming installments</h3><span class="more">{{ $upcoming->count() }} due</span></div>
        <div class="tw">
            <table>
                <thead><tr><th>Loan</th><th>#</th><th>Due</th><th class="num">Amount due</th><th class="num">Paid</th><th>Status</th></tr></thead>
                <tbody>
                    @forelse ($upcoming as $installment)
                        <tr>
                            <td><b>{{ $installment->loan?->loan_no ?? '—' }}</b></td>
                            <td>{{ $installment->installment_no }}</td>
                            <td>{{ $installment->due_date?->format('d M Y') }}</td>
                            <td class="num">{{ money($installment->total_due) }}</td>
                            <td class="num">{{ money($installment->amount_paid) }}</td>
                            <td><x-pill :status="$installment->status" /></td>
                        </tr>
                    @empty
                        <tr><td colspan="6"><div class="empty"><p>No upcoming installments.</p></div></td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <div class="c s6">
        <div class="chead"><h3>Repayment history</h3><span class="more">{{ $repayments->count() }} payments</span></div>
        <div class="tw">
            <table>
                <thead><tr><th>Receipt</th><th>Loan</th><th class="num">Amount</th><th class="num">Principal</th><th class="num">Interest</th><th>Channel</th><th>Date</th></tr></thead>
                <tbody>
                    @forelse ($repayments as $repayment)
                        <tr>
                            <td><b>{{ $repayment->receipt_no ?? '—' }}</b></td>
                            <td>{{ $repayment->loan?->loan_no ?? '—' }}</td>
                            <td class="num">{{ money($repayment->amount) }}</td>
                            <td class="num">{{ money($repayment->principal_amount) }}</td>
                            <td class="num">{{ money($repayment->interest_amount) }}</td>
                            <td>{{ str($repayment->channel ?? '—')->headline() }}</td>
                            <td>{{ $repayment->paid_on?->format('d M Y') }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="7"><div class="empty"><p>No repayments recorded yet.</p></div></td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>
@endsection
