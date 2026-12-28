<?php

namespace App\Http\Controllers\Member;

use App\Http\Controllers\Controller;
use App\Models\LoanProduct;
use App\Models\LoanRepayment;
use App\Models\LoanSchedule;
use App\Models\MemberDocument;
use App\Models\NextOfKin;
use App\Models\SavingsProduct;
use App\Models\SavingsTransaction;
use App\Models\ShareProduct;
use App\Models\ShareTransaction;
use App\Models\Ticket;
use App\Services\LoanService;
use App\Services\ProfilePhotoService;
use App\Services\SavingsService;
use App\Services\ShareService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\View\View;

/**
 * Member self-service portal: account views, loan applications, profile
 * maintenance, next-of-kin management, document uploads and support tickets.
 * Everything is scoped to the authenticated member on the `members` guard.
 */
class PortalController extends Controller
{
    public function savings(Request $request): View
    {
        $member = $request->user('members');

        $accounts = $member->savingsAccounts()
            ->with('product:id,name,code,type,interest_rate,interest_method')
            ->latest('opened_on')
            ->get();

        $projections = $accounts->mapWithKeys(
            fn ($account) => [$account->id => SavingsService::interestProjection($account)]
        );

        $accountFilter = $request->query('account');
        $typeFilter = $request->query('type');

        $transactions = SavingsTransaction::query()
            ->where('member_id', $member->id)
            ->when($accountFilter, fn ($q) => $q->where('savings_account_id', $accountFilter))
            ->when($typeFilter, fn ($q) => $q->where('type', $typeFilter))
            ->with('account:id,account_no')
            ->latest('value_date')
            ->latest('id')
            ->limit(50)
            ->get();

        // Last-12-month money flow, bucketed in PHP so it works on any driver.
        $flowStart = now()->startOfMonth()->subMonths(11)->toDateString();
        $flowTx = SavingsTransaction::query()
            ->where('member_id', $member->id)
            ->where('status', 'posted')
            ->whereNull('reversed_at')
            ->where('value_date', '>=', $flowStart)
            ->get(['type', 'amount', 'value_date']);

        $months = [];
        for ($i = 11; $i >= 0; $i--) {
            $months[now()->startOfMonth()->subMonths($i)->format('Y-m')] = now()->startOfMonth()->subMonths($i)->format('M Y');
        }

        $deposits = array_fill_keys(array_keys($months), 0.0);
        $withdrawals = array_fill_keys(array_keys($months), 0.0);
        foreach ($flowTx as $tx) {
            $key = $tx->value_date?->format('Y-m');
            if (! isset($months[$key])) {
                continue;
            }
            if ($tx->type === 'deposit') {
                $deposits[$key] += (float) $tx->amount;
            } elseif ($tx->type === 'withdrawal') {
                $withdrawals[$key] += (float) $tx->amount;
            }
        }

        $snap = SavingsService::balanceSnapshots($member, 12);

        // Lifetime totals by transaction type for the distribution donut.
        $typeTotals = SavingsTransaction::query()
            ->where('member_id', $member->id)
            ->where('status', 'posted')
            ->whereNull('reversed_at')
            ->selectRaw('type, COALESCE(SUM(amount), 0) as total')
            ->groupBy('type')
            ->pluck('total', 'type');

        return view('member.savings', [
            'member' => $member,
            'accounts' => $accounts,
            'projections' => $projections,
            'transactions' => $transactions,
            'accountFilter' => $accountFilter,
            'typeFilter' => $typeFilter,
            'txTypes' => $typeTotals->keys()->sort()->values(),
            'charts' => [
                'balance' => [
                    'type' => 'area',
                    'title' => 'Combined balance — last 12 months',
                    'subtitle' => 'Month-end balances across all your savings accounts',
                    'format' => 'money',
                    'labels' => $snap['labels'],
                    'series' => [[
                        'name' => 'Balance',
                        'format' => 'money',
                        'data' => $snap['values'],
                    ]],
                ],
                'flow' => [
                    'type' => 'grouped',
                    'title' => 'Money in vs money out',
                    'subtitle' => 'Deposits and withdrawals per month',
                    'format' => 'money',
                    'labels' => array_values($months),
                    'series' => [
                        ['name' => 'Deposits', 'format' => 'money', 'data' => array_values($deposits)],
                        ['name' => 'Withdrawals', 'format' => 'money', 'data' => array_values($withdrawals)],
                    ],
                ],
                'types' => [
                    'type' => 'donut',
                    'title' => 'Transaction value by type',
                    'subtitle' => 'All posted savings activity',
                    'format' => 'money',
                    'labels' => $typeTotals->keys()->map(fn ($t) => str($t)->headline()->toString())->all(),
                    'values' => $typeTotals->values()->map(fn ($v) => (float) $v)->all(),
                ],
            ],
            'savingsProducts' => SavingsProduct::query()
                ->where('status', 'active')
                ->whereNotIn('type', ['fixed', 'compulsory_deposit'])
                ->orderBy('name')
                ->get(),
            'pageTitle' => 'Savings',
            'pageSubtitle' => 'Your savings accounts, interest earnings and activity',
        ]);
    }

    /**
     * Members can open a new savings account on an active, non-term product.
     * An optional opening deposit is posted straight away on the `portal`
     * channel, mirroring how staff open accounts at the branch.
     */
    public function storeSavingsAccount(Request $request)
    {
        $member = $request->user('members');

        abort_unless($member->status === 'active', 403, 'Only active members can open savings accounts.');

        $data = $request->validate([
            'savings_product_id' => ['required', 'integer', 'exists:savings_products,id'],
            'opening_deposit' => ['nullable', 'numeric', 'min:0'],
        ]);

        $product = SavingsProduct::findOrFail($data['savings_product_id']);

        if ($product->status !== 'active' || in_array($product->type, ['fixed', 'compulsory_deposit'], true)) {
            return back()->withInput()->withErrors(['savings_product_id' => 'This savings product is not available for self-service.']);
        }

        $deposit = round((float) ($data['opening_deposit'] ?? 0), 2);

        if ($deposit > 0 && $deposit < (float) $product->min_deposit) {
            return back()->withInput()->withErrors(['opening_deposit' => 'The minimum opening deposit for '.$product->name.' is '.money($product->min_deposit).'.']);
        }

        if ($member->savingsAccounts()->where('savings_product_id', $product->id)->where('status', '!=', 'closed')->exists()) {
            return back()->withInput()->withErrors(['savings_product_id' => 'You already have an account for '.$product->name.'.']);
        }

        try {
            $account = SavingsService::openAccount($member->id, $product->id, $member->branch_id, 0);

            if ($deposit > 0) {
                SavingsService::deposit($account, $deposit, 'portal', 'Opening deposit');
            }
        } catch (\Throwable $e) {
            return back()->withInput()->withErrors(['form' => $e->getMessage()]);
        }

        return redirect()
            ->route('member.savings')
            ->with('status', 'Savings account '.$account->account_no.' opened'.($deposit > 0 ? ' with an opening deposit of '.money($deposit).'.' : '.'));
    }

    public function shares(Request $request): View
    {
        $member = $request->user('members');

        $accounts = $member->shareAccounts()
            ->with('product:id,name,code,share_value,min_shares,max_shares,dividend_rate')
            ->latest('opened_on')
            ->get();

        $accountFilter = $request->query('account');
        $typeFilter = $request->query('type');

        $transactions = ShareTransaction::query()
            ->where('member_id', $member->id)
            ->when($accountFilter, fn ($q) => $q->where('share_account_id', $accountFilter))
            ->when($typeFilter, fn ($q) => $q->where('type', $typeFilter))
            ->with('account:id,account_no')
            ->latest('transacted_on')
            ->latest('id')
            ->limit(50)
            ->get();

        // Last-12-month share movements, bucketed in PHP for driver portability.
        $flowStart = now()->startOfMonth()->subMonths(11)->toDateString();
        $flowTx = ShareTransaction::query()
            ->where('member_id', $member->id)
            ->where('status', 'posted')
            ->where('transacted_on', '>=', $flowStart)
            ->get(['type', 'amount', 'transacted_on']);

        $months = [];
        for ($i = 11; $i >= 0; $i--) {
            $months[now()->startOfMonth()->subMonths($i)->format('Y-m')] = now()->startOfMonth()->subMonths($i)->format('M Y');
        }

        $purchases = array_fill_keys(array_keys($months), 0.0);
        $other = array_fill_keys(array_keys($months), 0.0);
        foreach ($flowTx as $tx) {
            $key = $tx->transacted_on?->format('Y-m');
            if (! isset($months[$key])) {
                continue;
            }
            if ($tx->type === 'purchase') {
                $purchases[$key] += (float) $tx->amount;
            } else {
                $other[$key] += (float) $tx->amount;
            }
        }

        $snap = ShareService::capitalSnapshots($member, 12);

        // Capital value grouped by product for the distribution donut.
        $byProduct = $accounts
            ->groupBy(fn ($a) => $a->product?->name ?? 'Other')
            ->map(fn ($group) => round($group->sum('balance'), 2))
            ->filter(fn ($v) => $v > 0);

        $txTypes = ShareTransaction::query()
            ->where('member_id', $member->id)
            ->distinct()
            ->orderBy('type')
            ->pluck('type');

        return view('member.shares', [
            'member' => $member,
            'accounts' => $accounts,
            'transactions' => $transactions,
            'accountFilter' => $accountFilter,
            'typeFilter' => $typeFilter,
            'txTypes' => $txTypes,
            'shareProducts' => ShareProduct::query()
                ->where('status', 'active')
                ->orderBy('name')
                ->get(),
            'charts' => [
                'capital' => [
                    'type' => 'area',
                    'title' => 'Share capital — last 12 months',
                    'subtitle' => 'Month-end capital value across your share accounts',
                    'format' => 'money',
                    'labels' => $snap['labels'],
                    'series' => [[
                        'name' => 'Share capital',
                        'format' => 'money',
                        'data' => $snap['values'],
                    ]],
                ],
                'flow' => [
                    'type' => 'grouped',
                    'title' => 'Share movements per month',
                    'subtitle' => 'Purchases vs other share transactions',
                    'format' => 'money',
                    'labels' => array_values($months),
                    'series' => [
                        ['name' => 'Purchases', 'format' => 'money', 'data' => array_values($purchases)],
                        ['name' => 'Other movements', 'format' => 'money', 'data' => array_values($other)],
                    ],
                ],
                'products' => [
                    'type' => 'donut',
                    'title' => 'Capital by share product',
                    'subtitle' => 'Your share value distribution',
                    'format' => 'money',
                    'labels' => $byProduct->keys()->all(),
                    'values' => $byProduct->values()->all(),
                ],
            ],
            'pageTitle' => 'Shares',
            'pageSubtitle' => 'Your share capital, dividends and transactions',
        ]);
    }

    /**
     * Members can buy shares on active products. The account is created on
     * first purchase; quantity limits and pricing come from the product.
     */
    public function storeSharePurchase(Request $request)
    {
        $member = $request->user('members');

        abort_unless($member->status === 'active', 403, 'Only active members can purchase shares.');

        $data = $request->validate([
            'share_product_id' => ['required', 'integer', 'exists:share_products,id'],
            'shares' => ['required', 'integer', 'min:1'],
        ]);

        $product = ShareProduct::findOrFail($data['share_product_id']);

        if ($product->status !== 'active') {
            return back()->withInput()->withErrors(['share_product_id' => 'This share product is not available.']);
        }

        $shares = (int) $data['shares'];

        if ($product->min_shares > 0 && $shares < $product->min_shares) {
            return back()->withInput()->withErrors(['shares' => 'The minimum purchase for '.$product->name.' is '.number_format($product->min_shares).' shares.']);
        }

        $held = (int) $member->shareAccounts()->where('share_product_id', $product->id)->sum('shares');
        if ($product->max_shares !== null && $held + $shares > (int) $product->max_shares) {
            return back()->withInput()->withErrors(['shares' => 'This purchase would exceed the maximum holding of '.number_format($product->max_shares).' shares.']);
        }

        try {
            $account = ShareService::purchase($member->id, $product->id, $shares, null, 'portal');
        } catch (\Throwable $e) {
            return back()->withInput()->withErrors(['form' => $e->getMessage()]);
        }

        return redirect()
            ->route('member.shares')
            ->with('status', number_format($shares).' share'.($shares === 1 ? '' : 's').' of '.$product->name.' purchased — '.money($account->balance).' total value.');
    }

    /**
     * Self-service deposit or withdrawal on the member's own active savings
     * account, posted on the `portal` channel.
     */
    public function storeSavingsTransaction(Request $request)
    {
        $member = $request->user('members');

        abort_unless($member->status === 'active', 403, 'Only active members can move savings.');

        $data = $request->validate([
            'savings_account_id' => ['required', 'integer'],
            'type' => ['required', 'string', 'in:deposit,withdrawal'],
            'amount' => ['required', 'numeric', 'min:0.01'],
            'narration' => ['nullable', 'string', 'max:255'],
        ]);

        $account = $member->savingsAccounts()
            ->where('status', 'active')
            ->findOrFail($data['savings_account_id']);

        $amount = round((float) $data['amount'], 2);
        $narration = $data['narration'] ?? ($data['type'] === 'deposit' ? 'Portal top-up' : 'Portal withdrawal');

        try {
            $data['type'] === 'deposit'
                ? SavingsService::deposit($account, $amount, 'portal', $narration)
                : SavingsService::withdraw($account, $amount, 'portal', $narration);
        } catch (\Throwable $e) {
            return back()->withInput()->withErrors(['amount' => $e->getMessage()]);
        }

        return redirect()
            ->route('member.savings')
            ->with('status', ucfirst($data['type']).' of '.money($amount).' posted on '.$account->account_no.'.');
    }

    /**
     * Payment hub: repay a loan, buy shares or top up savings — either from
     * an external payment or directly from the member's savings balance.
     */
    public function payments(Request $request): View
    {
        $member = $request->user('members');

        return view('member.payments', [
            'member' => $member,
            'loans' => $member->loans()
                ->whereIn('status', ['disbursed', 'active', 'overdue'])
                ->where('outstanding_balance', '>', 0)
                ->with('product:id,name')
                ->latest('disbursed_on')
                ->get(),
            'shareProducts' => ShareProduct::query()
                ->where('status', 'active')
                ->orderBy('name')
                ->get(),
            'savingsAccounts' => $member->savingsAccounts()
                ->where('status', 'active')
                ->where('available_balance', '>', 0)
                ->with('product:id,name')
                ->get(),
            'pageTitle' => 'Make payment',
            'pageSubtitle' => 'Repay a loan, buy shares or top up your savings',
        ]);
    }

    public function storePayment(Request $request)
    {
        $member = $request->user('members');

        abort_unless($member->status === 'active', 403, 'Only active members can make payments.');

        return match ($request->input('type')) {
            'loan_repayment' => $this->storeLoanRepayment($request, $member),
            'share_purchase' => $this->storeSharePurchasePayment($request, $member),
            'savings_topup' => $this->storeSavingsTopUp($request, $member),
            default => back()->withErrors(['type' => 'Unknown payment type.']),
        };
    }

    protected function storeLoanRepayment(Request $request, $member)
    {
        $data = $request->validate([
            'loan_id' => ['required', 'integer'],
            'amount' => ['required', 'numeric', 'min:0.01'],
            'funding_source' => ['required', 'string', 'in:external,savings'],
            'savings_account_id' => ['nullable', 'integer'],
        ]);

        $loan = $member->loans()
            ->whereIn('status', ['disbursed', 'active', 'overdue'])
            ->where('outstanding_balance', '>', 0)
            ->findOrFail($data['loan_id']);

        $amount = round((float) $data['amount'], 2);

        try {
            DB::transaction(function () use ($member, $loan, $amount, $data) {
                $this->fundFromSavings($member, $data, $amount, 'Loan repayment '.$loan->loan_no);

                LoanService::repay(
                    $loan,
                    null,
                    $amount,
                    ($data['funding_source'] ?? 'external') === 'savings' ? 'savings' : 'portal',
                    'Member portal repayment',
                );
            });
        } catch (\Throwable $e) {
            return back()->withInput()->withErrors(['amount' => $e->getMessage()]);
        }

        return redirect()->route('member.payments')->with('status', 'Repayment of '.money($amount).' posted on '.$loan->loan_no.'.');
    }

    protected function storeSharePurchasePayment(Request $request, $member)
    {
        $data = $request->validate([
            'share_product_id' => ['required', 'integer', 'exists:share_products,id'],
            'shares' => ['required', 'integer', 'min:1'],
            'funding_source' => ['required', 'string', 'in:external,savings'],
            'savings_account_id' => ['nullable', 'integer'],
        ]);

        $product = ShareProduct::findOrFail($data['share_product_id']);

        if ($product->status !== 'active') {
            return back()->withInput()->withErrors(['share_product_id' => 'This share product is not available.']);
        }

        $shares = (int) $data['shares'];

        if ($product->min_shares > 0 && $shares < $product->min_shares) {
            return back()->withInput()->withErrors(['shares' => 'The minimum purchase for '.$product->name.' is '.number_format($product->min_shares).' shares.']);
        }

        $held = (int) $member->shareAccounts()->where('share_product_id', $product->id)->sum('shares');
        if ($product->max_shares !== null && $held + $shares > (int) $product->max_shares) {
            return back()->withInput()->withErrors(['shares' => 'This purchase would exceed the maximum holding of '.number_format($product->max_shares).' shares.']);
        }

        $cost = round($shares * (float) $product->share_value, 2);

        try {
            DB::transaction(function () use ($member, $product, $shares, $cost, $data) {
                $this->fundFromSavings($member, $data, $cost, 'Share purchase '.$product->name);

                ShareService::purchase($member->id, $product->id, $shares, null, 'portal');
            });
        } catch (\Throwable $e) {
            return back()->withInput()->withErrors(['shares' => $e->getMessage()]);
        }

        return redirect()->route('member.payments')->with('status', number_format($shares).' share'.($shares === 1 ? '' : 's').' of '.$product->name.' purchased for '.money($cost).'.');
    }

    protected function storeSavingsTopUp(Request $request, $member)
    {
        $data = $request->validate([
            'savings_account_id' => ['required', 'integer'],
            'amount' => ['required', 'numeric', 'min:0.01'],
        ]);

        $account = $member->savingsAccounts()
            ->where('status', 'active')
            ->findOrFail($data['savings_account_id']);

        $amount = round((float) $data['amount'], 2);

        try {
            SavingsService::deposit($account, $amount, 'portal', 'Member portal top-up');
        } catch (\Throwable $e) {
            return back()->withInput()->withErrors(['amount' => $e->getMessage()]);
        }

        return redirect()->route('member.payments')->with('status', 'Top-up of '.money($amount).' posted on '.$account->account_no.'.');
    }

    /**
     * Withdraw the payment amount from the member's chosen savings account
     * when the funding source is `savings`. No-op for external payments.
     *
     * @param  array<string, mixed>  $data
     */
    protected function fundFromSavings($member, array $data, float $amount, string $narration): void
    {
        if (($data['funding_source'] ?? 'external') !== 'savings') {
            return;
        }

        $account = $member->savingsAccounts()
            ->where('status', 'active')
            ->findOrFail($data['savings_account_id'] ?? 0);

        SavingsService::withdraw($account, $amount, 'portal', $narration);
    }

    public function loans(Request $request): View
    {
        $member = $request->user('members');

        $loans = $member->loans()
            ->with('product:id,name,code')
            ->latest('applied_on')
            ->get();

        $upcoming = LoanSchedule::query()
            ->whereIn('loan_id', $loans->pluck('id'))
            ->where('status', '!=', 'paid')
            ->with('loan:id,loan_no')
            ->orderBy('due_date')
            ->limit(15)
            ->get();

        $repayments = LoanRepayment::query()
            ->where('member_id', $member->id)
            ->where('status', 'posted')
            ->with('loan:id,loan_no')
            ->latest('paid_on')
            ->latest('id')
            ->limit(30)
            ->get();

        // Last-12-month disbursements vs repayments, bucketed in PHP.
        $flowStart = now()->startOfMonth()->subMonths(11)->toDateString();

        $disbursed = [];
        foreach ($loans->whereNotNull('disbursed_on')->filter(fn ($l) => $l->disbursed_on->toDateString() >= $flowStart) as $loan) {
            $key = $loan->disbursed_on->format('Y-m');
            $disbursed[$key] = ($disbursed[$key] ?? 0) + (float) ($loan->approved_amount ?? $loan->principal);
        }

        $repaid = LoanRepayment::query()
            ->where('member_id', $member->id)
            ->where('status', 'posted')
            ->where('paid_on', '>=', $flowStart)
            ->get(['amount', 'paid_on'])
            ->groupBy(fn ($r) => $r->paid_on?->format('Y-m'))
            ->map(fn ($g) => round($g->sum('amount'), 2));

        $months = [];
        for ($i = 11; $i >= 0; $i--) {
            $months[now()->startOfMonth()->subMonths($i)->format('Y-m')] = now()->startOfMonth()->subMonths($i)->format('M Y');
        }

        // Outstanding principal grouped by status, and repayable composition.
        $liveLoans = $loans->whereNotIn('status', ['rejected', 'cancelled']);
        $byStatus = $liveLoans
            ->groupBy('status')
            ->map(fn ($g) => round($g->sum('outstanding_balance'), 2))
            ->filter(fn ($v) => $v > 0);

        $composition = collect([
            'Principal' => $liveLoans->sum('principal'),
            'Interest' => $liveLoans->sum('total_interest'),
            'Fees' => $liveLoans->sum(fn ($l) => (float) $l->processing_fee + (float) $l->insurance_fee),
        ])->filter(fn ($v) => $v > 0);

        return view('member.loans', [
            'member' => $member,
            'loans' => $loans,
            'upcoming' => $upcoming,
            'repayments' => $repayments,
            'charts' => [
                'flow' => [
                    'type' => 'grouped',
                    'title' => 'Disbursements vs repayments',
                    'subtitle' => 'Last 12 months',
                    'format' => 'money',
                    'labels' => array_values($months),
                    'series' => [
                        ['name' => 'Disbursed', 'format' => 'money', 'data' => array_map(fn ($k) => round($disbursed[$k] ?? 0, 2), array_keys($months))],
                        ['name' => 'Repaid', 'format' => 'money', 'data' => array_map(fn ($k) => (float) ($repaid[$k] ?? 0), array_keys($months))],
                    ],
                ],
                'status' => [
                    'type' => 'donut',
                    'title' => 'Outstanding by status',
                    'subtitle' => 'Current loan balances',
                    'format' => 'money',
                    'labels' => $byStatus->keys()->map(fn ($s) => str($s)->headline()->toString())->all(),
                    'values' => $byStatus->values()->all(),
                ],
                'composition' => [
                    'type' => 'donut',
                    'title' => 'What you repay',
                    'subtitle' => 'Principal, interest and fees across live loans',
                    'format' => 'money',
                    'labels' => $composition->keys()->all(),
                    'values' => $composition->values()->map(fn ($v) => round((float) $v, 2))->all(),
                ],
            ],
            'pageTitle' => 'Loans',
            'pageSubtitle' => 'Your loan applications, balances and repayment schedule',
        ]);
    }

    public function tickets(Request $request): View
    {
        $member = $request->user('members');

        return view('member.tickets', [
            'member' => $member,
            'tickets' => $member->tickets()->latest()->limit(25)->get(),
            'categories' => ['general' => 'General enquiry', 'account' => 'Account issue', 'loan' => 'Loan support', 'savings' => 'Savings support', 'complaint' => 'Complaint', 'other' => 'Other'],
            'pageTitle' => 'Support',
            'pageSubtitle' => 'Raise a ticket and track its progress',
        ]);
    }

    public function storeTicket(Request $request)
    {
        $member = $request->user('members');

        $data = $request->validate([
            'category' => ['required', 'string', 'max:60'],
            'subject' => ['required', 'string', 'max:160'],
            'description' => ['nullable', 'string', 'max:2000'],
            'priority' => ['nullable', 'string', 'in:low,normal,high,urgent'],
        ]);

        DB::transaction(function () use ($member, $data) {
            Ticket::create([
                'ticket_no' => reference(Ticket::class, 'ticket_no', 'TK', 4),
                'member_id' => $member->id,
                'category' => $data['category'],
                'subject' => $data['subject'],
                'description' => $data['description'] ?? null,
                'priority' => $data['priority'] ?? 'normal',
                'status' => 'open',
            ]);
        });

        return redirect()->route('member.tickets')->with('status', 'Your support ticket has been submitted.');
    }

    public function loanApply(Request $request): View
    {
        return view('member.loan-apply', [
            'member' => $request->user('members'),
            'products' => LoanProduct::query()
                ->where('status', 'active')
                ->orderBy('name')
                ->get(),
            'pageTitle' => 'Apply for a loan',
            'pageSubtitle' => 'Submit a loan application for credit assessment',
        ]);
    }

    public function storeLoan(Request $request)
    {
        $member = $request->user('members');

        abort_unless($member->status === 'active', 403, 'Only active members can apply for loans.');

        $data = $request->validate([
            'loan_product_id' => ['required', 'integer', 'exists:loan_products,id'],
            'principal' => ['required', 'numeric', 'min:1'],
            'term_months' => ['required', 'integer', 'min:1', 'max:60'],
            'purpose' => ['nullable', 'string', 'max:500'],
        ]);

        try {
            $loan = LoanService::apply(null, [
                'member_id' => $member->id,
                'loan_product_id' => $data['loan_product_id'],
                'principal' => $data['principal'],
                'term_months' => $data['term_months'],
                'purpose' => $data['purpose'] ?? null,
                'application_channel' => 'portal',
            ]);
        } catch (\Throwable $e) {
            return back()->withInput()->withErrors(['form' => $e->getMessage()]);
        }

        return redirect()
            ->route('member.loans')
            ->with('status', 'Loan application '.$loan->loan_no.' submitted for assessment.');
    }

    /**
     * Members may update their own contact, employment, emergency-contact and
     * nominee details. Legal identity fields stay read-only.
     */
    public function updateProfile(Request $request)
    {
        $member = $request->user('members');

        $data = $request->validate([
            'first_name' => ['nullable', 'string', 'max:80'],
            'middle_name' => ['nullable', 'string', 'max:80'],
            'last_name' => ['nullable', 'string', 'max:80'],
            'date_of_birth' => ['nullable', 'date', 'before:today'],
            'gender' => ['nullable', 'string', 'in:male,female,other'],
            'marital_status' => ['nullable', 'string', 'in:single,married,widowed,divorced'],
            'nationality' => ['nullable', 'string', 'max:80'],
            'phone' => ['nullable', 'string', 'max:40'],
            'alt_phone' => ['nullable', 'string', 'max:40'],
            'email' => ['nullable', 'email', 'max:160'],
            'region' => ['nullable', 'string', 'max:120'],
            'district' => ['nullable', 'string', 'max:120'],
            'ward' => ['nullable', 'string', 'max:120'],
            'village' => ['nullable', 'string', 'max:120'],
            'address' => ['nullable', 'string', 'max:255'],
            'postal_address' => ['nullable', 'string', 'max:255'],
            'emergency_name' => ['nullable', 'string', 'max:160'],
            'emergency_relationship' => ['nullable', 'string', 'max:80'],
            'emergency_phone' => ['nullable', 'string', 'max:40'],
            'nominee_name' => ['nullable', 'string', 'max:160'],
            'nominee_relationship' => ['nullable', 'string', 'max:80'],
            'nominee_phone' => ['nullable', 'string', 'max:40'],
            'nominee_address' => ['nullable', 'string', 'max:255'],
            'occupation' => ['nullable', 'string', 'max:120'],
            'employer' => ['nullable', 'string', 'max:160'],
            'monthly_income' => ['nullable', 'numeric', 'min:0'],
            'business_name' => ['nullable', 'string', 'max:160'],
            'business_type' => ['nullable', 'string', 'max:120'],
        ]);

        if (array_key_exists('monthly_income', $data)) {
            $data['monthly_income'] = $data['monthly_income'] ?? 0;
        }

        $member->fill($data)->save();

        return redirect()->route('member.profile')->with('status', 'Profile updated.');
    }

    public function updatePhoto(Request $request)
    {
        $member = $request->user('members');

        $data = $request->validate(ProfilePhotoService::rules());

        $path = app(ProfilePhotoService::class)->replace($data['photo'], 'members/avatars', $member->photo_path);

        $member->forceFill(['photo_path' => $path])->save();

        return redirect()->route('member.profile', ['tab' => 'personal'])->with('status', 'Profile photo updated.');
    }

    public function removePhoto(Request $request)
    {
        $member = $request->user('members');

        app(ProfilePhotoService::class)->remove($member->photo_path);

        $member->forceFill(['photo_path' => null])->save();

        return redirect()->route('member.profile', ['tab' => 'personal'])->with('status', 'Profile photo removed.');
    }

    public function storeNextOfKin(Request $request)
    {
        $member = $request->user('members');

        $data = $request->validate($this->nokRules());

        $member->nextOfKin()->create($data);

        return redirect()->route('member.profile', ['tab' => 'next-of-kin'])->with('status', 'Next of kin added.');
    }

    public function updateNextOfKin(Request $request, NextOfKin $kin)
    {
        $this->assertOwns($request, $kin->member_id);

        $kin->update($request->validate($this->nokRules()));

        return redirect()->route('member.profile', ['tab' => 'next-of-kin'])->with('status', 'Next of kin updated.');
    }

    public function destroyNextOfKin(Request $request, NextOfKin $kin)
    {
        $this->assertOwns($request, $kin->member_id);

        $kin->delete();

        return redirect()->route('member.profile', ['tab' => 'next-of-kin'])->with('status', 'Next of kin removed.');
    }

    public function storeDocument(Request $request)
    {
        $member = $request->user('members');

        $data = $request->validate([
            'type' => ['required', 'string', 'in:national_id,nida,passport,passport_photo,proof_of_address,birth_certificate,payslip,other'],
            'file' => ['required', 'file', 'mimes:pdf,jpg,jpeg,png,webp', 'max:5120'],
        ]);

        $path = $data['file']->store('member-documents/'.$member->member_no, 'public');

        MemberDocument::create([
            'member_id' => $member->id,
            'type' => $data['type'],
            'title' => Str::headline($data['type']),
            'file_path' => $path,
            'status' => 'pending',
        ]);

        return redirect()->route('member.profile', ['tab' => 'documents'])->with('status', 'Document uploaded — pending verification.');
    }

    /**
     * @return array<string, array<int, string>>
     */
    protected function nokRules(): array
    {
        return [
            'name' => ['required', 'string', 'max:160'],
            'relationship' => ['nullable', 'string', 'max:80'],
            'phone' => ['nullable', 'string', 'max:40'],
            'address' => ['nullable', 'string', 'max:255'],
        ];
    }

    protected function assertOwns(Request $request, int $memberId): void
    {
        abort_unless($request->user('members')?->id === $memberId, 403);
    }

    public function profile(Request $request): View
    {
        $member = $request->user('members')->loadMissing(['branch', 'organization', 'nextOfKin']);

        return view('member.profile', [
            'member' => $member,
            'documents' => MemberDocument::query()
                ->where('member_id', $member->id)
                ->latest()
                ->get(),
            'tickets' => $member->tickets()->latest()->limit(8)->get(),
            'tab' => $request->query('tab', 'overview'),
            'docTypes' => [
                'national_id' => 'National ID', 'nida' => 'NIDA card', 'passport' => 'Passport',
                'passport_photo' => 'Passport-size photo', 'proof_of_address' => 'Proof of address',
                'birth_certificate' => 'Birth certificate', 'payslip' => 'Payslip / income proof', 'other' => 'Other',
            ],
            'pageTitle' => 'My profile',
            'pageSubtitle' => 'Your membership, personal details and documents',
        ]);
    }
}
