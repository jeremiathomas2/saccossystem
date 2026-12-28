@extends('layouts.app')

@section('content')
<div class="filterbar">
    <a class="bt gh" href="{{ route('member.loans') }}">‹ Back to loans</a>
</div>

@if ($errors->has('form'))
    <div class="alert er" style="margin-top:14px">{{ $errors->first('form') }}</div>
@endif

<div class="g" style="margin-top:14px">
    <div class="c s7">
        <div class="chead"><h3>Loan application</h3></div>
        <form method="POST" action="{{ route('member.loans.store') }}" data-guard>
            @csrf
            <div class="grid2">
                <div class="field" style="grid-column:1/-1">
                    <label for="l-product">Loan product <span class="req">*</span></label>
                    <select class="inp" id="l-product" name="loan_product_id" required>
                        <option value="">— select product —</option>
                        @foreach ($products as $product)
                            <option value="{{ $product->id }}" @selected((string) old('loan_product_id') === (string) $product->id)>
                                {{ $product->name }} — {{ pct($product->interest_rate) }} p.a. · {{ money_short($product->min_amount) }}–{{ money_short($product->max_amount) }}
                            </option>
                        @endforeach
                    </select>
                    @error('loan_product_id')<div class="err">{{ $message }}</div>@enderror
                </div>
                <div class="field">
                    <label for="l-principal">Amount requested (TZS) <span class="req">*</span></label>
                    <input class="inp" id="l-principal" name="principal" type="number" step="any" min="1" value="{{ old('principal') }}" required>
                    @error('principal')<div class="err">{{ $message }}</div>@enderror
                </div>
                <div class="field">
                    <label for="l-term">Term (months) <span class="req">*</span></label>
                    <input class="inp" id="l-term" name="term_months" type="number" min="1" max="60" value="{{ old('term_months') }}" required>
                    @error('term_months')<div class="err">{{ $message }}</div>@enderror
                </div>
                <div class="field" style="grid-column:1/-1">
                    <label for="l-purpose">Purpose of loan</label>
                    <textarea class="inp" id="l-purpose" name="purpose" rows="3" maxlength="500">{{ old('purpose') }}</textarea>
                    @error('purpose')<div class="err">{{ $message }}</div>@enderror
                </div>
            </div>
            <button class="bt" type="submit" style="margin-top:10px">Submit application</button>
        </form>
    </div>

    <div class="c s5">
        <div class="chead"><h3>Products &amp; rates</h3></div>
        <div class="tw">
            <table>
                <thead><tr><th>Product</th><th class="num">Rate p.a.</th><th class="num">Min</th><th class="num">Max</th><th>Repayment</th></tr></thead>
                <tbody>
                    @foreach ($products as $product)
                        <tr>
                            <td><b>{{ $product->name }}</b></td>
                            <td class="num">{{ pct($product->interest_rate) }}</td>
                            <td class="num">{{ money_short($product->min_amount) }}</td>
                            <td class="num">{{ money_short($product->max_amount) }}</td>
                            <td>{{ \Illuminate\Support\Str::headline($product->repayment_frequency ?? 'monthly') }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        <p class="muted" style="font-size:12px;margin-top:10px">Your application is assessed by the credit team. Approval, amount and terms are at the cooperative's discretion.</p>
    </div>
</div>
@endsection
