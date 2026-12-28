<?php

namespace App\Http\Controllers\Api\Member;

use App\Http\Controllers\Controller;
use App\Models\LoanSchedule;
use App\Models\Member;
use App\Models\SavingsTransaction;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class DashboardController extends Controller
{
    public function index(Request $request): array
    {
        /** @var Member $member */
        $member = $request->attributes->get('api_principal');

        $savingsBalance = (float) $member->savingsAccounts()->sum('balance');
        $shareBalance = (float) $member->shareAccounts()->sum('balance');

        $activeLoans = $member->loans()
            ->whereIn('status', ['disbursed', 'active', 'overdue'])
            ->get();

        $outstandingLoans = (float) $activeLoans->sum('outstanding_balance');

        $nextInstallment = LoanSchedule::query()
            ->join('loans', 'loans.id', '=', 'loan_schedules.loan_id')
            ->where('loans.member_id', $member->id)
            ->whereIn('loans.status', ['disbursed', 'active', 'overdue'])
            ->where('loan_schedules.status', '!=', 'paid')
            ->orderBy('loan_schedules.due_date')
            ->select('loan_schedules.*', 'loans.loan_no', 'loans.id as loan_id')
            ->first();

        $recent = $this->recentTransactions($member);

        return [
            'member' => [
                'member_no' => $member->member_no,
                'name' => $member->full_name,
                'status' => $member->status,
                'branch' => $member->branch?->name,
            ],
            'summary' => [
                'savings_balance' => $savingsBalance,
                'share_balance' => $shareBalance,
                'outstanding_loans' => $outstandingLoans,
                'active_loans' => $activeLoans->count(),
            ],
            'next_installment' => $nextInstallment ? [
                'loan_id' => $nextInstallment->loan_id,
                'loan_no' => $nextInstallment->loan_no,
                'installment_no' => $nextInstallment->installment_no,
                'due_date' => $nextInstallment->due_date,
                'total_due' => (float) $nextInstallment->total_due,
                'status' => $nextInstallment->status,
            ] : null,
            'recent_transactions' => $recent,
        ];
    }

    /**
     * Merge the member's savings, share and loan transactions into one
     * newest-first feed for the dashboard.
     */
    protected function recentTransactions(Member $member): array
    {
        $savings = SavingsTransaction::query()
            ->where('member_id', $member->id)
            ->latest('id')
            ->limit(6)
            ->get()
            ->map(fn (SavingsTransaction $t) => [
                'kind' => 'savings',
                'id' => $t->id,
                'type' => $t->type,
                'title' => ucfirst($t->type),
                'amount' => (float) $t->amount,
                'direction' => $t->type === 'deposit' ? 'credit' : 'debit',
                'status' => $t->status,
                'reference' => $t->reference,
                'date' => $t->created_at?->toDateString(),
                'narration' => $t->narration,
            ]);

        $repayments = DB::table('loan_repayments')
            ->join('loans', 'loans.id', '=', 'loan_repayments.loan_id')
            ->where('loan_repayments.member_id', $member->id)
            ->where('loan_repayments.status', 'posted')
            ->orderByDesc('loan_repayments.id')
            ->limit(4)
            ->get(['loan_repayments.id', 'loan_repayments.receipt_no', 'loan_repayments.amount', 'loan_repayments.status', 'loan_repayments.paid_on', 'loan_repayments.created_at', 'loans.loan_no'])
            ->map(fn ($r) => [
                'kind' => 'loan_repayment',
                'id' => $r->id,
                'type' => 'loan_repayment',
                'title' => 'Loan repayment',
                'amount' => (float) $r->amount,
                'direction' => 'debit',
                'status' => $r->status,
                'reference' => $r->receipt_no,
                'date' => $r->paid_on ?? $r->created_at,
                'narration' => 'Loan '.$r->loan_no,
            ]);

        return $savings->concat($repayments)
            ->sortByDesc(fn (array $t) => $t['date'])
            ->take(10)
            ->values()
            ->all();
    }
}
