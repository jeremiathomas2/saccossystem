<?php

namespace App\Http\Controllers\Api\Member;

use App\Http\Controllers\Controller;
use App\Models\Loan;
use App\Models\LoanProduct;
use App\Models\LoanRepayment;
use App\Models\Member;
use App\Services\LoanService;
use Illuminate\Http\Request;
use RuntimeException;

class LoanController extends Controller
{
    public function products(): array
    {
        $products = LoanProduct::query()
            ->where('status', 'active')
            ->orderBy('name')
            ->get()
            ->map(fn (LoanProduct $p) => [
                'id' => $p->id,
                'name' => $p->name,
                'code' => $p->code,
                'category' => $p->category,
                'interest_rate' => (float) $p->interest_rate,
                'interest_method' => $p->interest_method,
                'min_amount' => (float) $p->min_amount,
                'max_amount' => (float) $p->max_amount,
                'min_term_months' => (int) $p->min_term_months,
                'max_term_months' => (int) $p->max_term_months,
                'repayment_frequency' => $p->repayment_frequency,
                'processing_fee_rate' => (float) $p->processing_fee_rate,
                'requires_guarantor' => (bool) $p->requires_guarantor,
                'requires_collateral' => (bool) $p->requires_collateral,
            ])
            ->values()
            ->all();

        return ['data' => $products];
    }

    public function index(Request $request): array
    {
        /** @var Member $member */
        $member = $request->attributes->get('api_principal');

        $loans = $member->loans()
            ->with('product:id,name,code')
            ->latest('id')
            ->get()
            ->map(fn (Loan $l) => $this->loanPayload($l))
            ->values()
            ->all();

        return ['data' => $loans];
    }

    public function show(Request $request, int $id): array
    {
        /** @var Member $member */
        $member = $request->attributes->get('api_principal');

        $loan = $member->loans()
            ->with(['product', 'guarantors', 'collaterals'])
            ->findOrFail($id);

        $schedule = $loan->schedules()
            ->orderBy('installment_no')
            ->get()
            ->map(fn ($s) => [
                'installment_no' => $s->installment_no,
                'due_date' => $s->due_date,
                'principal_due' => (float) $s->principal_due,
                'interest_due' => (float) $s->interest_due,
                'total_due' => (float) $s->total_due,
                'amount_paid' => (float) $s->amount_paid,
                'status' => $s->status,
                'paid_on' => $s->paid_on,
            ])
            ->all();

        $repayments = $loan->repayments()
            ->latest('id')
            ->limit(20)
            ->get()
            ->map(fn (LoanRepayment $r) => [
                'id' => $r->id,
                'receipt_no' => $r->receipt_no,
                'amount' => (float) $r->amount,
                'principal_amount' => (float) $r->principal_amount,
                'interest_amount' => (float) $r->interest_amount,
                'channel' => $r->channel,
                'status' => $r->status,
                'paid_on' => $r->paid_on,
            ])
            ->all();

        return [
            'data' => array_merge($this->loanPayload($loan), [
                'product' => $loan->product ? [
                    'id' => $loan->product->id,
                    'name' => $loan->product->name,
                    'code' => $loan->product->code,
                ] : null,
                'schedule' => $schedule,
                'repayments' => $repayments,
                'guarantors_count' => $loan->guarantors->count(),
                'collaterals_count' => $loan->collaterals->count(),
                'rejection_reason' => $loan->rejection_reason,
                'recommendation' => $loan->recommendation,
            ]),
        ];
    }

    /**
     * Submit a loan application on behalf of the authenticated member.
     * Routed through LoanService so schedules, fees and rules match the web app.
     */
    public function store(Request $request): array
    {
        /** @var Member $member */
        $member = $request->attributes->get('api_principal');

        $data = $request->validate([
            'loan_product_id' => ['required', 'integer', 'exists:loan_products,id'],
            'principal' => ['required', 'numeric', 'min:1'],
            'term_months' => ['required', 'integer', 'min:1', 'max:360'],
            'purpose' => ['nullable', 'string', 'max:255'],
        ]);

        try {
            $loan = LoanService::apply(null, [
                'member_id' => $member->id,
                'branch_id' => $member->branch_id,
                'loan_product_id' => $data['loan_product_id'],
                'principal' => $data['principal'],
                'term_months' => $data['term_months'],
                'purpose' => $data['purpose'] ?? null,
                'applied_on' => now()->toDateString(),
            ]);

            $loan->forceFill(['application_channel' => 'mobile'])->save();
        } catch (RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return ['data' => $this->loanPayload($loan->refresh())];
    }

    /**
     * Record a mobile loan repayment request. The repayment is only posted
     * after a cashier confirms it; until then it stays pending.
     */
    public function storeRepayment(Request $request, int $id): array
    {
        /** @var Member $member */
        $member = $request->attributes->get('api_principal');

        $data = $request->validate([
            'amount' => ['required', 'numeric', 'min:100'],
            'channel' => ['nullable', 'string', 'max:32'],
            'idempotency_key' => ['nullable', 'string', 'max:64'],
        ]);

        $loan = $member->loans()->findOrFail($id);

        if (! in_array($loan->status, ['disbursed', 'active', 'overdue'], true)) {
            throw new RuntimeException('Repayments can only be made on a disbursed loan.');
        }

        if (! empty($data['idempotency_key'])) {
            $existing = LoanRepayment::query()
                ->where('loan_id', $loan->id)
                ->where('status', 'pending')
                ->where('narration', 'like', '%'.$data['idempotency_key'].'%')
                ->first();

            if ($existing) {
                return ['data' => $this->repaymentPayload($existing), 'duplicate' => true];
            }
        }

        $repayment = LoanRepayment::create([
            'loan_id' => $loan->id,
            'member_id' => $member->id,
            'receipt_no' => reference(LoanRepayment::class, 'receipt_no', 'RCT', 6),
            'amount' => round((float) $data['amount'], 2),
            'principal_amount' => 0,
            'interest_amount' => 0,
            'fee_amount' => 0,
            'penalty_amount' => 0,
            'channel' => 'mobile',
            'paid_on' => now()->toDateString(),
            'posted_by' => null,
            'status' => 'pending',
            'narration' => 'Mobile repayment request '.($data['idempotency_key'] ?? ''),
        ]);

        return ['data' => $this->repaymentPayload($repayment), 'duplicate' => false];
    }

    protected function repaymentPayload(LoanRepayment $r): array
    {
        return [
            'id' => $r->id,
            'receipt_no' => $r->receipt_no,
            'loan_id' => $r->loan_id,
            'amount' => (float) $r->amount,
            'status' => $r->status,
            'channel' => $r->channel,
            'created_at' => $r->created_at?->toIso8601String(),
        ];
    }

    protected function loanPayload(Loan $l): array
    {
        return [
            'id' => $l->id,
            'loan_no' => $l->loan_no,
            'status' => $l->status,
            'principal' => (float) $l->principal,
            'approved_amount' => (float) $l->approved_amount,
            'outstanding_balance' => (float) $l->outstanding_balance,
            'total_repayable' => (float) $l->total_repayable,
            'total_paid' => (float) $l->total_paid,
            'interest_rate' => (float) $l->interest_rate,
            'term_months' => (int) $l->term_months,
            'purpose' => $l->purpose,
            'applied_on' => $l->applied_on?->toDateString(),
            'disbursed_on' => $l->disbursed_on?->toDateString(),
            'next_due_on' => $l->next_due_on?->toDateString(),
            'maturity_on' => $l->maturity_on?->toDateString(),
            'progress_percent' => $l->progressPercent(),
            'product_name' => $l->product?->name,
        ];
    }
}
