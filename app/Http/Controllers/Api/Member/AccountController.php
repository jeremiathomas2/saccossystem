<?php

namespace App\Http\Controllers\Api\Member;

use App\Http\Controllers\Controller;
use App\Models\Member;
use App\Models\SavingsAccount;
use App\Models\SavingsTransaction;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class AccountController extends Controller
{
    /**
     * All of the member's savings and share accounts.
     */
    public function index(Request $request): array
    {
        /** @var Member $member */
        $member = $request->attributes->get('api_principal');

        $savings = $member->savingsAccounts()
            ->with('product:id,name,code,type,interest_rate')
            ->get()
            ->map(fn (SavingsAccount $a) => [
                'id' => $a->id,
                'kind' => 'savings',
                'account_no' => $a->account_no,
                'product' => $a->product?->name,
                'product_code' => $a->product?->code,
                'type' => $a->product?->type,
                'interest_rate' => $a->product ? (float) $a->product->interest_rate : null,
                'balance' => (float) $a->balance,
                'available_balance' => (float) $a->available_balance,
                'status' => $a->status,
                'opened_on' => $a->opened_on?->toDateString(),
            ]);

        $shares = $member->shareAccounts()
            ->with('product:id,name,code')
            ->get()
            ->map(fn ($a) => [
                'id' => $a->id,
                'kind' => 'shares',
                'account_no' => $a->account_no,
                'product' => $a->product?->name,
                'product_code' => $a->product?->code,
                'shares' => (float) $a->shares,
                'balance' => (float) $a->balance,
                'status' => $a->status,
                'opened_on' => $a->opened_on?->toDateString(),
            ]);

        return [
            'savings' => $savings->values()->all(),
            'shares' => $shares->values()->all(),
        ];
    }

    /**
     * Paginated transaction feed across all of the member's accounts.
     */
    public function transactions(Request $request): array
    {
        /** @var Member $member */
        $member = $request->attributes->get('api_principal');

        $accountId = $request->query('account_id');

        $savingsQuery = SavingsTransaction::query()
            ->where('member_id', $member->id)
            ->when($accountId, fn ($q) => $q->where('savings_account_id', $accountId))
            ->select('id', 'reference', 'type', 'amount', 'balance_after', 'channel', 'narration', 'status', 'value_date', 'created_at')
            ->latest('id');

        $repayments = DB::table('loan_repayments')
            ->join('loans', 'loans.id', '=', 'loan_repayments.loan_id')
            ->where('loan_repayments.member_id', $member->id)
            ->orderByDesc('loan_repayments.id')
            ->get(['loan_repayments.id', 'loan_repayments.receipt_no as reference', 'loan_repayments.amount', 'loan_repayments.status', 'loan_repayments.paid_on', 'loan_repayments.created_at', 'loans.loan_no as narration']);

        $shareTxns = DB::table('share_transactions')
            ->where('member_id', $member->id)
            ->when($accountId, fn ($q) => $q->where('share_account_id', $accountId))
            ->orderByDesc('id')
            ->get(['id', 'reference', 'type', 'amount', 'balance_after', 'narration', 'status', 'transacted_on as value_date', 'created_at']);

        $items = collect()
            ->concat($savingsQuery->get()->map(fn ($t) => [
                'kind' => 'savings',
                'id' => $t->id,
                'reference' => $t->reference,
                'type' => $t->type,
                'title' => ucfirst(str_replace('_', ' ', $t->type)),
                'amount' => (float) $t->amount,
                'direction' => in_array($t->type, ['deposit', 'interest', 'dividend'], true) ? 'credit' : 'debit',
                'balance_after' => (float) $t->balance_after,
                'channel' => $t->channel,
                'narration' => $t->narration,
                'status' => $t->status,
                'date' => $t->value_date ?? $t->created_at?->toDateString(),
            ]))
            ->concat($repayments->map(fn ($t) => [
                'kind' => 'loan_repayment',
                'id' => $t->id,
                'reference' => $t->reference,
                'type' => 'loan_repayment',
                'title' => 'Loan repayment',
                'amount' => (float) $t->amount,
                'direction' => 'debit',
                'balance_after' => null,
                'channel' => null,
                'narration' => $t->narration,
                'status' => $t->status,
                'date' => $t->paid_on ?? substr((string) $t->created_at, 0, 10),
            ]))
            ->concat($shareTxns->map(fn ($t) => [
                'kind' => 'shares',
                'id' => $t->id,
                'reference' => $t->reference,
                'type' => $t->type,
                'title' => ucfirst(str_replace('_', ' ', $t->type)),
                'amount' => (float) $t->amount,
                'direction' => in_array($t->type, ['purchase', 'dividend', 'bonus'], true) ? 'debit' : 'credit',
                'balance_after' => (float) $t->balance_after,
                'channel' => null,
                'narration' => $t->narration,
                'status' => $t->status,
                'date' => $t->value_date ?? substr((string) $t->created_at, 0, 10),
            ]));

        if ($kind = $request->query('kind')) {
            $items = $items->where('kind', $kind);
        }
        if ($type = $request->query('type')) {
            $items = $items->where('type', $type);
        }
        if ($status = $request->query('status')) {
            $items = $items->where('status', $status);
        }
        if ($search = trim((string) $request->query('q', ''))) {
            $items = $items->filter(fn (array $t) => str_contains(strtolower($t['reference'].' '.$t['narration']), strtolower($search)));
        }

        $page = max(1, (int) $request->query('page', 1));
        $perPage = min(50, max(5, (int) $request->query('per_page', 20)));
        $sorted = $items->sortByDesc('date')->values();
        $total = $sorted->count();

        return [
            'data' => $sorted->forPage($page, $perPage)->values()->all(),
            'meta' => [
                'current_page' => $page,
                'per_page' => $perPage,
                'total' => $total,
                'last_page' => max(1, (int) ceil($total / $perPage)),
            ],
        ];
    }

    /**
     * Record a mobile deposit *request*. The balance is only moved after a
     * cashier confirms the request through the staff API — the member never
     * sees a posted transaction before backend confirmation.
     */
    public function storeDeposit(Request $request): array
    {
        /** @var Member $member */
        $member = $request->attributes->get('api_principal');

        $data = $request->validate([
            'account_id' => ['required', 'integer'],
            'amount' => ['required', 'numeric', 'min:100'],
            'channel' => ['nullable', 'string', 'max:32'],
            'narration' => ['nullable', 'string', 'max:255'],
            'idempotency_key' => ['nullable', 'string', 'max:64'],
        ]);

        $account = SavingsAccount::query()
            ->where('member_id', $member->id)
            ->findOrFail($data['account_id']);

        if ($account->status !== 'active') {
            throw new RuntimeException('This account is not active.');
        }

        // Idempotent retry: return the existing pending request.
        if (! empty($data['idempotency_key'])) {
            $existing = SavingsTransaction::query()
                ->where('member_id', $member->id)
                ->where('channel', 'mobile')
                ->where('status', 'pending')
                ->where('narration', 'like', '%'.$data['idempotency_key'].'%')
                ->first();

            if ($existing) {
                return ['data' => $this->depositPayload($existing), 'duplicate' => true];
            }
        }

        $amount = round((float) $data['amount'], 2);

        $transaction = SavingsTransaction::create([
            'savings_account_id' => $account->id,
            'member_id' => $member->id,
            'branch_id' => $account->branch_id,
            'reference' => reference(SavingsTransaction::class, 'reference', 'ST', 6),
            'type' => 'deposit',
            'amount' => $amount,
            'balance_after' => (float) $account->balance,
            'channel' => 'mobile',
            'narration' => trim(($data['narration'] ?? 'Mobile deposit').' '.($data['idempotency_key'] ?? '')),
            'status' => 'pending',
            'value_date' => now()->toDateString(),
            'posted_by' => null,
        ]);

        return ['data' => $this->depositPayload($transaction), 'duplicate' => false];
    }

    protected function depositPayload(SavingsTransaction $t): array
    {
        return [
            'id' => $t->id,
            'reference' => $t->reference,
            'account_id' => $t->savings_account_id,
            'amount' => (float) $t->amount,
            'status' => $t->status,
            'channel' => $t->channel,
            'narration' => $t->narration,
            'created_at' => $t->created_at?->toIso8601String(),
        ];
    }
}
