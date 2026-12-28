@extends('layouts.app')

@section('content')
<div class="filterbar">
    <span class="more">Member {{ $member->member_no }} · {{ $member->branch?->name ?? 'Head office' }} · Member since {{ $member->joined_on?->format('M Y') ?? '—' }}</span>
    <a class="bt sm" href="{{ route('member.payments') }}"><x-icon name="ref" />Make payment</a>
</div>

<div class="scs" style="margin-top:14px">
    <a class="sc" href="{{ route('member.savings') }}"><span class="sc-ic"><x-icon name="sav" /></span><span class="sc-tx"><b>Savings</b><small>Accounts &amp; transactions</small></span><span class="sc-go"><x-icon name="next" /></span></a>
    <a class="sc" href="{{ route('member.shares') }}"><span class="sc-ic"><x-icon name="shr" /></span><span class="sc-tx"><b>Shares</b><small>Share capital</small></span><span class="sc-go"><x-icon name="next" /></span></a>
    <a class="sc" href="{{ route('member.loans') }}"><span class="sc-ic"><x-icon name="lon" /></span><span class="sc-tx"><b>Loans</b><small>Applications &amp; schedule</small></span><span class="sc-go"><x-icon name="next" /></span></a>
    <a class="sc" href="{{ route('member.loans.apply') }}"><span class="sc-ic"><x-icon name="plus" /></span><span class="sc-tx"><b>Apply for loan</b><small>New credit application</small></span><span class="sc-go"><x-icon name="next" /></span></a>
    <a class="sc" href="{{ route('member.payments') }}"><span class="sc-ic"><x-icon name="ref" /></span><span class="sc-tx"><b>Make payment</b><small>Repay, buy shares, top up</small></span><span class="sc-go"><x-icon name="next" /></span></a>
    <a class="sc" href="{{ route('member.tickets') }}"><span class="sc-ic"><x-icon name="crm" /></span><span class="sc-tx"><b>Support</b><small>Tickets &amp; help</small></span><span class="sc-go"><x-icon name="next" /></span></a>
    <a class="sc" href="{{ route('member.profile', ['tab' => 'documents']) }}"><span class="sc-ic"><x-icon name="doc" /></span><span class="sc-tx"><b>Documents</b><small>KYC uploads</small></span><span class="sc-go"><x-icon name="next" /></span></a>
    <a class="sc" href="{{ route('member.profile', ['tab' => 'contact']) }}"><span class="sc-ic"><x-icon name="mem" /></span><span class="sc-tx"><b>My profile</b><small>Contact, NOK &amp; docs</small></span><span class="sc-go"><x-icon name="next" /></span></a>
</div>

<div class="g" style="margin-top:14px">
    <x-kpi label="Available savings" :value="money($savingsTotal)" :highlight="true" />
    <x-kpi label="Share capital" :value="money($shareTotal)" />
    <x-kpi label="Active loans" :value="$activeLoans" />
    <x-kpi label="Loan balance" :value="money($outstandingTotal)" />
</div>

@include('member.analytics', ['analytics' => $analytics])
@endsection
