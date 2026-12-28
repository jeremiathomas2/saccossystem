<?php

namespace App\Http\Controllers\Api\Staff;

use App\Http\Controllers\Controller;
use App\Models\LoanRepayment;
use App\Models\SavingsAccount;
use App\Models\SavingsTransaction;
use App\Models\User;
use App\Services\LoanService;
use App\Services\SavingsService;
use Illuminate\Http\Request;
use RuntimeException;

/**
 * Cashier operations: pending mobile deposit/repayment requests and their
 * confirmation, which posts the real transaction through the domain services.
 */
class CashierController extends Controller
{
    public function pendingRequests(Request $request): array
    {
        $this->authorizeStaff($request, 'cashier.view', 'cashier.transaction', 'savings.view', 'loan.view');

        $deposits = SavingsTransaction::query()
            ->where('status', 'pending')
            ->where('channel', 'mobile')
            ->with(['account:id,account_no', 'member:id,first_name,middle_name,last_name,member_no'])
            ->latest('id')
            ->limit(50)
            ->get()
            ->map(fn (SavingsTransaction $t) => [
                'id' => $t->id,
                'kind' => 'deposit',
                'reference' => $t->reference,
                'amount' => (float) $t->amount,
                'account_no' => $t->account?->account_no,
                'member' => $t->member?->full_name,
                'member_no' => $t->member?->member_no,
                'narration' => $t->narration,
                'created_at' => $t->created_at?->toIso8601String(),
            ])
            ->all();

        $repayments = LoanRepayment::query()
            ->where('status', 'pending')
            ->where('channel', 'mobile')
            ->with(['loan:id,loan_no', 'member:id,first_name,middle_name,last_name,member_no'])
            ->latest('id')
            ->limit(50)
            ->get()
            ->map(fn (LoanRepayment $r) => [
                'id' => $r->id,
                'kind' => 'repayment',
                'reference' => $r->receipt_no,
                'amount' => (float) $r->amount,
                'loan_no' => $r->loan?->loan_no,
                'member' => $r->member?->full_name,
                'member_no' => $r->member?->member_no,
                'narration' => $r->narration,
                'created_at' => $r->created_at?->toIso8601String(),
            ])
            ->all();

        return ['data' => array_merge($deposits, $repayments)];
    }

    /**
     * Confirm a pending mobile deposit: posts it through SavingsService so
     * balances and the ledger stay consistent, then removes the request row.
     */
    public function confirmDeposit(Request $request, int $id): array
    {
        /** @var User $user */
        $user = $request->attributes->get('api_principal');
        $this->authorizeStaff($request, 'cashier.transaction', 'savings.transaction', 'savings.approve');

        $pending = SavingsTransaction::query()
            ->where('status', 'pending')
            ->where('channel', 'mobile')
            ->findOrFail($id);

        $account = SavingsAccount::findOrFail($pending->savings_account_id);

        try {
            $posted = SavingsService::deposit(
                $account,
                (float) $pending->amount,
                'mobile',
                'Mobile deposit confirmed · '.$pending->reference,
            );
        } catch (RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        $pending->delete();

        return [
            'data' => [
                'reference' => $posted->reference,
                'status' => $posted->status,
                'amount' => (float) $posted->amount,
                'balance_after' => (float) $posted->balance_after,
            ],
        ];
    }

    /**
     * Confirm a pending mobile loan repayment through LoanService::repay.
     */
    public function confirmRepayment(Request $request, int $id): array
    {
        /** @var User $user */
        $user = $request->attributes->get('api_principal');
        $this->authorizeStaff($request, 'cashier.transaction', 'loan.repay');

        $pending = LoanRepayment::query()
            ->where('status', 'pending')
            ->where('channel', 'mobile')
            ->with('loan')
            ->findOrFail($id);

        try {
            $posted = LoanService::repay(
                $pending->loan,
                $user,
                (float) $pending->amount,
                'mobile',
                'Mobile repayment confirmed · '.$pending->receipt_no,
            );
        } catch (RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        $pending->delete();

        return [
            'data' => [
                'receipt_no' => $posted->receipt_no,
                'status' => $posted->status,
                'amount' => (float) $posted->amount,
            ],
        ];
    }

    /**
     * Discard a pending mobile deposit request without posting it.
     */
    public function rejectDeposit(Request $request, int $id): array
    {
        $this->authorizeStaff($request, 'cashier.transaction', 'savings.transaction', 'savings.approve');

        SavingsTransaction::query()
            ->where('status', 'pending')
            ->where('channel', 'mobile')
            ->findOrFail($id)
            ->delete();

        return ['message' => 'Request rejected.'];
    }

    /**
     * Discard a pending mobile loan repayment request without posting it.
     */
    public function rejectRepayment(Request $request, int $id): array
    {
        $this->authorizeStaff($request, 'cashier.transaction', 'loan.repay');

        LoanRepayment::query()
            ->where('status', 'pending')
            ->where('channel', 'mobile')
            ->findOrFail($id)
            ->delete();

        return ['message' => 'Request rejected.'];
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
}
