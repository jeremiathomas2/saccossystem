@extends('layouts.app')

@section('content')
@php
    /** @var \App\Models\Loan $record */
    $record->loadMissing(['member', 'product', 'branch', 'officer', 'approver', 'schedules', 'repayments', 'guarantors', 'collaterals', 'approvals.approver']);
@endphp

<div class="filterbar">
    <a class="bt gh" href="{{ route('modules.index', $key) }}">‹ Back to {{ $def['title'] }}</a>
    <span style="flex:1"></span>
    @include('modules.partials.record-bar')
</div>

<div class="g">
    <div class="c s3 h">
        <div class="lb">Outstanding balance</div>
        <div class="k">{{ money_short($record->outstanding_balance) }}</div>
        <span class="dl">{{ pct($record->progressPercent()) }} repaid</span>
    </div>
    <div class="c s3">
        <div class="lb">Principal</div>
        <div class="k">{{ money_short($record->principal) }}</div>
        <span class="dl flat">{{ $record->term_months }} months · {{ pct($record->interest_rate) }}</span>
    </div>
    <div class="c s3">
        <div class="lb">Total repayable</div>
        <div class="k">{{ money_short($record->total_repayable) }}</div>
        <span class="dl flat">Interest {{ money_short($record->total_interest) }}</span>
    </div>
    <div class="c s3">
        <div class="lb">Status</div>
        <div class="k"><span class="pill p-{{ status_class($record->status) }}">{{ $record->status }}</span></div>
        <span class="dl flat">{{ $record->days_in_arrears > 0 ? $record->days_in_arrears.' days in arrears' : 'Not in arrears' }}</span>
    </div>

    <div class="c s4">
        <h3>Loan details</h3>
        <div class="row"><div><b>{{ $record->loan_no }}</b><div class="lb">Loan number</div></div></div>
        <div class="row"><div><b>{{ $record->member?->full_name ?? '—' }}</b><div class="lb">{{ $record->member?->member_no }}</div></div></div>
        <div class="row"><div><b>{{ $record->product?->name ?? '—' }}</b><div class="lb">Loan product</div></div></div>
        <div class="row"><div><b>{{ $record->branch?->name ?? '—' }}</b><div class="lb">Branch</div></div></div>
        <div class="row"><div><b>{{ $record->applied_on?->format('d M Y') ?? '—' }}</b><div class="lb">Applied on</div></div></div>
        <div class="row"><div><b>{{ $record->disbursed_on?->format('d M Y') ?? 'Not disbursed' }}</b><div class="lb">Disbursed on</div></div></div>
        <div class="row"><div><b>{{ $record->maturity_on?->format('d M Y') ?? '—' }}</b><div class="lb">Maturity</div></div></div>
        <div class="row"><div><b>{{ $record->next_due_on?->format('d M Y') ?? '—' }}</b><div class="lb">Next due</div></div></div>
    </div>

    <div class="c s8">
        <h3>Repayment schedule <span class="more">{{ $record->schedules->count() }} instalments</span></h3>
        <div class="tw" data-table>
            <table>
                <thead><tr><th>#</th><th>Due date</th><th>Principal</th><th>Interest</th><th>Total due</th><th>Paid</th><th>Status</th></tr></thead>
                <tbody>
                    @forelse ($record->schedules as $instalment)
                        <tr>
                            <td>{{ $instalment->installment_no }}</td>
                            <td>{{ $instalment->due_date?->format('d M Y') }}</td>
                            <td>{{ money_short($instalment->principal_due) }}</td>
                            <td>{{ money_short($instalment->interest_due) }}</td>
                            <td>{{ money_short($instalment->total_due) }}</td>
                            <td>{{ money_short($instalment->amount_paid) }}</td>
                            <td><span class="pill p-{{ status_class($instalment->status) }}">{{ $instalment->status }}</span></td>
                        </tr>
                    @empty
                        <tr><td colspan="7"><div class="empty"><p>No schedule has been generated.</p></div></td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <div class="c s6">
        <h3>Repayments <span class="more">total {{ money_short($record->total_paid) }}</span></h3>
        <div class="tw" data-table>
            <table>
                <thead><tr><th>Receipt</th><th>Date</th><th>Amount</th><th>Channel</th><th>Status</th></tr></thead>
                <tbody>
                    @forelse ($record->repayments as $repayment)
                        <tr>
                            <td><b>{{ $repayment->receipt_no }}</b></td>
                            <td>{{ $repayment->paid_on?->format('d M Y') }}</td>
                            <td>{{ money_short($repayment->amount) }}</td>
                            <td>{{ ucfirst($repayment->channel) }}</td>
                            <td><span class="pill p-{{ status_class($repayment->status) }}">{{ $repayment->status }}</span></td>
                        </tr>
                    @empty
                        <tr><td colspan="5"><div class="empty"><p>No repayments recorded.</p></div></td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <div class="c s6">
        <h3>Approval trail</h3>
        @forelse ($record->approvals as $approval)
            <div class="row">
                <div>
                    <b>{{ ucfirst(str_replace('_', ' ', $approval->stage)) }}</b>
                    <div class="lb">{{ $approval->approver?->name ?? 'Unassigned' }} · {{ $approval->decided_at?->format('d M Y H:i') ?? 'pending' }}</div>
                    @if ($approval->comments)<div class="lb">{{ $approval->comments }}</div>@endif
                </div>
                <div class="r">
                    <span class="pill p-{{ status_class($approval->decision ?? 'pending') }}">{{ $approval->decision ?? 'pending' }}</span>
                    <div class="lb">{{ money_short($approval->amount) }}</div>
                </div>
            </div>
        @empty
            <div class="empty"><p>No approvals recorded.</p></div>
        @endforelse
    </div>

    @if ($record->guarantors->isNotEmpty() || $record->collaterals->isNotEmpty())
        <div class="c s12">
            <h3>Guarantors &amp; collateral</h3>
            <div class="tw" data-table>
                <table>
                    <thead><tr><th>Type</th><th>Name / description</th><th>Relationship / category</th><th>Value</th><th>Status</th></tr></thead>
                    <tbody>
                        @foreach ($record->guarantors as $guarantor)
                            <tr>
                                <td><b>Guarantor</b></td>
                                <td>{{ $guarantor->guarantor_name }}</td>
                                <td>{{ $guarantor->relationship ?? '—' }}</td>
                                <td>{{ money_short($guarantor->guaranteed_amount) }}</td>
                                <td><span class="pill p-{{ status_class($guarantor->status) }}">{{ $guarantor->status }}</span></td>
                            </tr>
                        @endforeach
                        @foreach ($record->collaterals as $collateral)
                            <tr>
                                <td><b>Collateral</b></td>
                                <td>{{ $collateral->description ?? $collateral->type }}</td>
                                <td>{{ $collateral->type ?? '—' }}</td>
                                <td>{{ money_short($collateral->verified_value ?: $collateral->estimated_value) }}</td>
                                <td><span class="pill p-{{ status_class($collateral->status) }}">{{ $collateral->status }}</span></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    @endif
</div>
@endsection
