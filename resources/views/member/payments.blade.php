@extends('layouts.app')

@section('content')
@php
    $hasLoans = $loans->isNotEmpty();
    $hasShares = $shareProducts->isNotEmpty();
    $hasSavings = $savingsAccounts->isNotEmpty();
@endphp

<div class="chead" style="margin-bottom:12px">
    <div>
        <h3 style="margin-bottom:2px">Make payment</h3>
        <div class="sub">Repay a loan, buy shares or top up your savings — pay externally or from your savings balance</div>
    </div>
</div>

<div class="g">
    {{-- Loan repayment --}}
    <div class="c s12">
        <div class="chead">
            <div>
                <h3 style="margin-bottom:2px">Loan repayment</h3>
                <div class="sub">Post a repayment against your active loan</div>
            </div>
            <span class="pill {{ $hasLoans ? 'p-ok' : 'p-wa' }}">{{ $loans->count() }} repayable</span>
        </div>

        @if ($hasLoans)
            <form method="POST" action="{{ route('member.payments.store') }}" class="pay-form" data-guard>
                @csrf
                <input type="hidden" name="type" value="loan_repayment">
                <div class="pay-grid">
                    <div class="field">
                        <label for="pay-loan">Loan <span class="req">*</span></label>
                        <select class="inp" id="pay-loan" name="loan_id" required>
                            @foreach ($loans as $loan)
                                <option value="{{ $loan->id }}" @selected((string) old('loan_id') === (string) $loan->id)>
                                    {{ $loan->loan_no }} — {{ $loan->product?->name }} · outstanding {{ money($loan->outstanding_balance) }}
                                </option>
                            @endforeach
                        </select>
                        @error('loan_id')<div class="err">{{ $message }}</div>@enderror
                    </div>
                    <div class="field">
                        <label for="pay-loan-amount">Amount (TZS) <span class="req">*</span></label>
                        <input class="inp" id="pay-loan-amount" name="amount" type="number" min="0.01" step="0.01" value="{{ old('amount') }}" required>
                        @error('amount')<div class="err">{{ $message }}</div>@enderror
                    </div>
                    <div class="field">
                        <label>Pay from <span class="req">*</span></label>
                        <div class="flex" style="gap:14px;padding-top:8px">
                            <label class="flex" style="gap:6px;font-size:13px;font-weight:600;color:var(--mu)">
                                <input type="radio" name="funding_source" value="external" @checked(old('funding_source', 'external') === 'external')>
                                External payment
                            </label>
                            <label class="flex" style="gap:6px;font-size:13px;font-weight:600;color:var(--mu)">
                                <input type="radio" name="funding_source" value="savings" @checked(old('funding_source') === 'savings') @disabled(! $hasSavings)>
                                From savings
                            </label>
                        </div>
                    </div>
                    <div class="field" data-fund-savings @if (old('funding_source') !== 'savings') hidden @endif>
                        <label for="pay-loan-sav">Savings account <span class="req">*</span></label>
                        <select class="inp" id="pay-loan-sav" name="savings_account_id">
                            <option value="">Choose account…</option>
                            @foreach ($savingsAccounts as $account)
                                <option value="{{ $account->id }}" @selected((string) old('savings_account_id') === (string) $account->id)>
                                    {{ $account->account_no }} — available {{ money($account->available_balance) }}
                                </option>
                            @endforeach
                        </select>
                    </div>
                    <div class="field pay-act">
                        <button class="bt" type="submit"><x-icon name="ref" />Post repayment</button>
                    </div>
                </div>
                @error('form')<div class="err" style="margin-top:8px">{{ $message }}</div>@enderror
            </form>
        @else
            <div class="empty"><p>No loans available for repayment.</p></div>
        @endif
    </div>

    {{-- Share purchase --}}
    <div class="c s12" style="margin-top:14px">
        <div class="chead">
            <div>
                <h3 style="margin-bottom:2px">Buy shares</h3>
                <div class="sub">Purchase share capital from any active share product</div>
            </div>
            <span class="pill {{ $hasShares ? 'p-ok' : 'p-wa' }}">{{ $shareProducts->count() }} products</span>
        </div>

        @if ($hasShares)
            <form method="POST" action="{{ route('member.payments.store') }}" class="pay-form" data-guard>
                @csrf
                <input type="hidden" name="type" value="share_purchase">
                <div class="pay-grid">
                    <div class="field">
                        <label for="pay-shr-product">Share product <span class="req">*</span></label>
                        <select class="inp" id="pay-shr-product" name="share_product_id" required>
                            @foreach ($shareProducts as $product)
                                <option value="{{ $product->id }}" @selected((string) old('share_product_id') === (string) $product->id)>
                                    {{ $product->name }} — {{ money($product->share_value) }} per share{{ $product->min_shares > 0 ? ' · min '.number_format($product->min_shares) : '' }}
                                </option>
                            @endforeach
                        </select>
                        @error('share_product_id')<div class="err">{{ $message }}</div>@enderror
                    </div>
                    <div class="field">
                        <label for="pay-shr-shares">Number of shares <span class="req">*</span></label>
                        <input class="inp" id="pay-shr-shares" name="shares" type="number" min="1" step="1" value="{{ old('shares') }}" required>
                        @error('shares')<div class="err">{{ $message }}</div>@enderror
                    </div>
                    <div class="field">
                        <label>Pay from <span class="req">*</span></label>
                        <div class="flex" style="gap:14px;padding-top:8px">
                            <label class="flex" style="gap:6px;font-size:13px;font-weight:600;color:var(--mu)">
                                <input type="radio" name="funding_source" value="external" @checked(old('funding_source', 'external') === 'external')>
                                External payment
                            </label>
                            <label class="flex" style="gap:6px;font-size:13px;font-weight:600;color:var(--mu)">
                                <input type="radio" name="funding_source" value="savings" @checked(old('funding_source') === 'savings') @disabled(! $hasSavings)>
                                From savings
                            </label>
                        </div>
                    </div>
                    <div class="field" data-fund-savings @if (old('funding_source') !== 'savings') hidden @endif>
                        <label for="pay-shr-sav">Savings account <span class="req">*</span></label>
                        <select class="inp" id="pay-shr-sav" name="savings_account_id">
                            <option value="">Choose account…</option>
                            @foreach ($savingsAccounts as $account)
                                <option value="{{ $account->id }}" @selected((string) old('savings_account_id') === (string) $account->id)>
                                    {{ $account->account_no }} — available {{ money($account->available_balance) }}
                                </option>
                            @endforeach
                        </select>
                    </div>
                    <div class="field pay-act">
                        <button class="bt" type="submit"><x-icon name="shr" />Purchase shares</button>
                    </div>
                </div>
                @error('form')<div class="err" style="margin-top:8px">{{ $message }}</div>@enderror
            </form>
        @else
            <div class="empty"><p>No share products available right now.</p></div>
        @endif
    </div>

    {{-- Savings top-up --}}
    <div class="c s12" style="margin-top:14px">
        <div class="chead">
            <div>
                <h3 style="margin-bottom:2px">Savings top-up</h3>
                <div class="sub">Add funds to your savings account</div>
            </div>
            <a class="bt gh sm" href="{{ route('member.savings') }}">View savings</a>
        </div>

        @if ($hasSavings)
            <form method="POST" action="{{ route('member.payments.store') }}" class="pay-form" data-guard>
                @csrf
                <input type="hidden" name="type" value="savings_topup">
                <div class="pay-grid">
                    <div class="field">
                        <label for="pay-sav-account">Savings account <span class="req">*</span></label>
                        <select class="inp" id="pay-sav-account" name="savings_account_id" required>
                            @foreach ($savingsAccounts as $account)
                                <option value="{{ $account->id }}" @selected((string) old('savings_account_id') === (string) $account->id)>
                                    {{ $account->account_no }} — {{ $account->product?->name }} · available {{ money($account->available_balance) }}
                                </option>
                            @endforeach
                        </select>
                        @error('savings_account_id')<div class="err">{{ $message }}</div>@enderror
                    </div>
                    <div class="field">
                        <label for="pay-sav-amount">Amount (TZS) <span class="req">*</span></label>
                        <input class="inp" id="pay-sav-amount" name="amount" type="number" min="0.01" step="0.01" value="{{ old('amount') }}" required>
                        @error('amount')<div class="err">{{ $message }}</div>@enderror
                    </div>
                    <div class="field pay-act">
                        <button class="bt" type="submit"><x-icon name="sav" />Top up savings</button>
                    </div>
                </div>
                @error('form')<div class="err" style="margin-top:8px">{{ $message }}</div>@enderror
            </form>
        @else
            <div class="empty"><p>No active savings accounts with available balance.</p></div>
        @endif
    </div>
</div>
@endsection

@push('scripts')
<script>
    (() => {
        document.querySelectorAll('.pay-form').forEach((form) => {
            const sync = () => {
                const source = form.querySelector('input[name="funding_source"]:checked')?.value || 'external';
                form.querySelectorAll('[data-fund-savings]').forEach((block) => {
                    block.hidden = source !== 'savings';
                    const select = block.querySelector('select');
                    if (select) select.required = source === 'savings';
                });
            };
            form.querySelectorAll('input[name="funding_source"]').forEach((radio) =>
                radio.addEventListener('change', sync));
            sync();
        });
    })();
</script>
@endpush
