<?php

namespace App\Http\Controllers\Api\Staff;

use App\Http\Controllers\Controller;
use App\Models\Loan;
use App\Models\User;
use App\Services\LoanService;
use Illuminate\Http\Request;
use RuntimeException;

class LoanController extends Controller
{
    /**
     * Loan applications awaiting review/decision.
     */
    public function index(Request $request): array
    {
        $this->authorizeStaff($request, 'loan.view');

        $status = $request->query('status');

        $query = Loan::query()
            ->with(['member:id,first_name,middle_name,last_name,member_no,phone', 'product:id,name,code', 'branch:id,name'])
            ->latest('id');

        if ($status) {
            $query->where('status', $status);
        } else {
            $query->whereIn('status', ['submitted', 'under_review', 'recommended', 'approved']);
        }

        $loans = $query->limit(100)->get()->map(fn (Loan $l) => $this->payload($l))->values()->all();

        return ['data' => $loans];
    }

    public function show(Request $request, int $id): array
    {
        $this->authorizeStaff($request, 'loan.view');

        $loan = Loan::query()
            ->with(['member', 'product', 'branch', 'guarantors', 'collaterals', 'approvals.approver:id,name'])
            ->findOrFail($id);

        return [
            'data' => array_merge($this->payload($loan), [
                'member' => [
                    'id' => $loan->member?->id,
                    'name' => $loan->member?->full_name,
                    'member_no' => $loan->member?->member_no,
                    'phone' => $loan->member?->phone,
                ],
                'branch' => $loan->branch?->name,
                'purpose' => $loan->purpose,
                'rejection_reason' => $loan->rejection_reason,
                'recommendation' => $loan->recommendation,
                'guarantors' => $loan->guarantors->map(fn ($g) => [
                    'name' => $g->guarantor_name,
                    'relationship' => $g->relationship,
                    'phone' => $g->phone,
                    'guaranteed_amount' => (float) $g->guaranteed_amount,
                    'status' => $g->status,
                ])->all(),
                'collaterals' => $loan->collaterals->map(fn ($c) => [
                    'type' => $c->type,
                    'description' => $c->description,
                    'estimated_value' => (float) $c->estimated_value,
                    'status' => $c->status,
                ])->all(),
                'approvals' => $loan->approvals->map(fn ($a) => [
                    'stage' => $a->stage,
                    'decision' => $a->decision,
                    'amount' => (float) $a->amount,
                    'comments' => $a->comments,
                    'approver' => $a->approver?->name,
                    'decided_at' => $a->decided_at?->toDateTimeString(),
                ])->all(),
                'schedule' => $loan->schedules->map(fn ($s) => [
                    'installment_no' => $s->installment_no,
                    'due_date' => $s->due_date,
                    'total_due' => (float) $s->total_due,
                    'amount_paid' => (float) $s->amount_paid,
                    'status' => $s->status,
                ])->all(),
            ]),
        ];
    }

    /**
     * Loan officer recommendation — moves the application to 'recommended'.
     */
    public function recommend(Request $request, int $id): array
    {
        /** @var User $user */
        $user = $request->attributes->get('api_principal');
        $this->authorizeStaff($request, 'loan.recommend', 'loan.assess');

        $data = $request->validate([
            'comments' => ['nullable', 'string', 'max:2000'],
        ]);

        $loan = Loan::findOrFail($id);

        if (! in_array($loan->status, ['submitted', 'under_review'], true)) {
            throw new RuntimeException('This application is not awaiting assessment.');
        }

        $loan->forceFill([
            'status' => 'recommended',
            'recommendation' => $data['comments'] ?? null,
            'officer_id' => $user->id,
        ])->save();

        return ['data' => $this->payload($loan->refresh())];
    }

    /**
     * Credit decision — approve or reject, delegated to LoanService so the
     * approval limit and audit trail rules are enforced server-side.
     */
    public function decide(Request $request, int $id): array
    {
        /** @var User $user */
        $user = $request->attributes->get('api_principal');
        $this->authorizeStaff($request, 'loan.approve');

        $data = $request->validate([
            'decision' => ['required', 'in:approved,rejected'],
            'amount' => ['required_if:decision,approved', 'nullable', 'numeric', 'min:0'],
            'comments' => ['nullable', 'string', 'max:2000'],
        ]);

        $loan = Loan::findOrFail($id);

        try {
            $loan = LoanService::approve(
                $loan,
                $user,
                (float) ($data['amount'] ?? $loan->principal),
                $data['decision'],
                $data['comments'] ?? null,
            );
        } catch (RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return ['data' => $this->payload($loan)];
    }

    protected function authorizeStaff(Request $request, string ...$permissions): void
    {
        /** @var User $user */
        $user = $request->attributes->get('api_principal');

        abort_unless($user instanceof User, 403);

        if ($user->isSuperAdmin()) {
            return;
        }

        foreach ($permissions as $permission) {
            if ($user->hasPermission($permission)) {
                return;
            }
        }

        abort(403, 'You do not have permission to perform this action.');
    }

    protected function payload(Loan $l): array
    {
        return [
            'id' => $l->id,
            'loan_no' => $l->loan_no,
            'status' => $l->status,
            'principal' => (float) $l->principal,
            'approved_amount' => (float) $l->approved_amount,
            'outstanding_balance' => (float) $l->outstanding_balance,
            'total_repayable' => (float) $l->total_repayable,
            'interest_rate' => (float) $l->interest_rate,
            'term_months' => (int) $l->term_months,
            'purpose' => $l->purpose,
            'applied_on' => $l->applied_on?->toDateString(),
            'next_due_on' => $l->next_due_on?->toDateString(),
            'product_name' => $l->product?->name,
            'member_name' => $l->member?->full_name,
            'member_no' => $l->member?->member_no,
            'channel' => $l->application_channel,
            'created_at' => $l->created_at?->toIso8601String(),
        ];
    }
}
