<?php

namespace App\Services;

use App\Models\ActivityLog;
use App\Models\Loan;
use App\Models\LoanApproval;
use App\Models\LoanProduct;
use App\Models\LoanRepayment;
use App\Models\Member;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Full loan lifecycle: application, assessment, approval, disbursement and
 * repayment. Interest and amortisation are calculated once and frozen into a
 * repayment schedule so that every downstream figure is reproducible.
 */
class LoanService
{
    /**
     * Register a loan application and generate its repayment schedule.
     */
    public static function apply(?User $user, array $data): Loan
    {
        return DB::transaction(function () use ($user, $data) {
            $product = LoanProduct::findOrFail($data['loan_product_id']);
            $member = Member::findOrFail($data['member_id']);

            $principal = round((float) $data['principal'], 2);
            $term = max(1, (int) $data['term_months']);
            $rate = (float) $product->interest_rate;
            $method = $product->interest_method ?: 'declining_balance';

            if ($product->min_amount > 0 && $principal < (float) $product->min_amount) {
                throw new RuntimeException('Amount is below the minimum for '.$product->name.'.');
            }
            if ($product->max_amount > 0 && $principal > (float) $product->max_amount) {
                throw new RuntimeException('Amount exceeds the maximum for '.$product->name.'.');
            }

            $processingFee = round($principal * (float) $product->processing_fee_rate / 100, 2);
            $insuranceFee = round($principal * (float) $product->insurance_fee_rate / 100, 2);

            [$totalInterest, $rows] = static::buildSchedule($principal, $rate, $term, $method);
            $totalRepayable = round($principal + $totalInterest, 2);

            $loan = Loan::create([
                'loan_no' => reference(Loan::class, 'loan_no', 'LN', 6),
                'member_id' => $member->id,
                'branch_id' => $data['branch_id'] ?? $member->branch_id,
                'loan_product_id' => $product->id,
                'principal' => $principal,
                'interest_rate' => $rate,
                'interest_method' => $method,
                'term_months' => $term,
                'repayment_frequency' => $product->repayment_frequency ?: 'monthly',
                'purpose' => $data['purpose'] ?? null,
                'applied_on' => $data['applied_on'] ?? now()->toDateString(),
                'status' => 'submitted',
                'approved_amount' => 0,
                'outstanding_balance' => 0,
                'total_repayable' => $totalRepayable,
                'total_interest' => $totalInterest,
                'total_paid' => 0,
                'processing_fee' => $processingFee,
                'insurance_fee' => $insuranceFee,
                'officer_id' => $user?->id,
                'credit_officer_id' => $user?->id,
                'application_channel' => $data['application_channel'] ?? 'branch',
                'par_bucket' => 'current',
            ]);

            $firstDue = CarbonImmutable::now()->addMonth()->startOfMonth();
            foreach ($rows as $index => $row) {
                $loan->schedules()->create([
                    'installment_no' => $index + 1,
                    'due_date' => $firstDue->addMonths($index)->toDateString(),
                    'principal_due' => $row['principal'],
                    'interest_due' => $row['interest'],
                    'fee_due' => 0,
                    'penalty_due' => 0,
                    'total_due' => round($row['principal'] + $row['interest'], 2),
                    'status' => 'pending',
                ]);
            }

            ActivityLog::record('loan.apply', 'Loan application '.$loan->loan_no.' for '.$member->full_name, $loan, [
                'principal' => $principal,
                'term_months' => $term,
            ]);

            return $loan;
        });
    }

    /**
     * Approve (or reject) a loan, subject to the approver's financial limit.
     */
    public static function approve(Loan $loan, User $user, float $amount, string $decision = 'approved', ?string $comments = null): Loan
    {
        if (! in_array($loan->status, ['submitted', 'under_review', 'recommended'], true)) {
            throw new RuntimeException('This loan is not awaiting a credit decision.');
        }

        if ($decision === 'approved' && ! $user->isSuperAdmin() && $user->approvalLimit() > 0 && $amount > $user->approvalLimit()) {
            throw new RuntimeException('Approval exceeds your authorised limit of '.money($user->approvalLimit()).'.');
        }

        return DB::transaction(function () use ($loan, $user, $amount, $decision, $comments) {
            LoanApproval::create([
                'loan_id' => $loan->id,
                'stage' => 'credit_committee',
                'approver_id' => $user->id,
                'approver_role' => $user->primaryRole()?->slug,
                'decision' => $decision,
                'amount' => round($amount, 2),
                'comments' => $comments,
                'decided_at' => now(),
            ]);

            $loan->update([
                'status' => $decision === 'approved' ? 'approved' : 'rejected',
                'approved_amount' => $decision === 'approved' ? round($amount, 2) : 0,
                'approved_by' => $user->id,
                'recommendation' => $comments,
                'rejection_reason' => $decision === 'rejected' ? $comments : null,
            ]);

            ActivityLog::record('loan.'.$decision, 'Loan '.$loan->loan_no.' '.$decision, $loan, ['amount' => $amount]);

            return $loan->refresh();
        });
    }

    /**
     * Disburse an approved loan and post the cash movement to the ledger.
     */
    public static function disburse(Loan $loan, ?User $user = null): Loan
    {
        if ($loan->status !== 'approved') {
            throw new RuntimeException('Only approved loans can be disbursed.');
        }

        return DB::transaction(function () use ($loan, $user) {
            $amount = round((float) $loan->approved_amount, 2);
            $disbursedOn = now();
            $maturity = $disbursedOn->copy()->addMonths((int) $loan->term_months);

            $loan->update([
                'status' => 'disbursed',
                'disbursed_on' => $disbursedOn->toDateString(),
                'first_due_on' => $disbursedOn->copy()->addMonth()->startOfMonth()->toDateString(),
                'maturity_on' => $maturity->toDateString(),
                'next_due_on' => $loan->schedules()->orderBy('installment_no')->value('due_date'),
                'outstanding_balance' => $amount,
                'par_bucket' => 'current',
            ]);

            AccountingService::postEntry([
                'narration' => 'Loan disbursement · '.$loan->loan_no,
                'branch_id' => $loan->branch_id,
                'source_type' => Loan::class,
                'source_id' => $loan->id,
            ], [
                ['account_id' => AccountingService::accountId('1100'), 'debit' => $amount, 'credit' => 0],
                ['account_id' => AccountingService::accountId('1000'), 'debit' => 0, 'credit' => $amount],
            ], $user);

            ActivityLog::record('loan.disburse', 'Disbursed loan '.$loan->loan_no, $loan, ['amount' => $amount]);

            return $loan->refresh();
        });
    }

    /**
     * Post a repayment against the loan, allocating it across scheduled
     * installments oldest-first (interest before principal) and to the ledger.
     */
    public static function repay(Loan $loan, ?User $user, float $amount, string $channel = 'cashier', ?string $narration = null): LoanRepayment
    {
        if (! in_array($loan->status, ['disbursed', 'active', 'overdue'], true)) {
            throw new RuntimeException('Repayments can only be posted against a disbursed loan.');
        }

        if ($amount <= 0) {
            throw new RuntimeException('Repayment amount must be greater than zero.');
        }

        return DB::transaction(function () use ($loan, $user, $amount, $channel, $narration) {
            $remaining = round($amount, 2);
            $principalPaid = 0.0;
            $interestPaid = 0.0;

            $schedules = $loan->schedules()->where('status', '!=', 'paid')->orderBy('installment_no')->get();

            foreach ($schedules as $schedule) {
                if ($remaining <= 0) {
                    break;
                }

                $dueInterest = round((float) $schedule->interest_due - (float) $schedule->interest_paid, 2);
                $duePrincipal = round((float) $schedule->principal_due - (float) $schedule->principal_paid, 2);
                $outstanding = round($dueInterest + $duePrincipal, 2);

                if ($outstanding <= 0) {
                    continue;
                }

                $applied = min($remaining, $outstanding);
                $toInterest = min($applied, max(0, $dueInterest));
                $toPrincipal = round($applied - $toInterest, 2);

                $schedule->interest_paid = round((float) $schedule->interest_paid + $toInterest, 2);
                $schedule->principal_paid = round((float) $schedule->principal_paid + $toPrincipal, 2);
                $schedule->amount_paid = round((float) $schedule->amount_paid + $applied, 2);
                $schedule->status = $schedule->amount_paid >= (float) $schedule->total_due ? 'paid' : 'partial';
                $schedule->paid_on = $schedule->status === 'paid' ? now()->toDateString() : null;
                $schedule->save();

                $principalPaid = round($principalPaid + $toPrincipal, 2);
                $interestPaid = round($interestPaid + $toInterest, 2);
                $remaining = round($remaining - $applied, 2);
            }

            if ($remaining > 0) {
                $principalPaid = round($principalPaid + $remaining, 2);
            }

            $repayment = LoanRepayment::create([
                'loan_id' => $loan->id,
                'member_id' => $loan->member_id,
                'receipt_no' => reference(LoanRepayment::class, 'receipt_no', 'RCT', 6),
                'amount' => round($amount, 2),
                'principal_amount' => $principalPaid,
                'interest_amount' => $interestPaid,
                'fee_amount' => 0,
                'penalty_amount' => 0,
                'channel' => $channel,
                'paid_on' => now()->toDateString(),
                'posted_by' => $user?->id,
                'status' => 'posted',
                'narration' => $narration ?? 'Loan repayment',
            ]);

            $newOutstanding = round(max(0, (float) $loan->outstanding_balance - $principalPaid), 2);
            $nextDue = $loan->schedules()->where('status', '!=', 'paid')->orderBy('installment_no')->value('due_date');

            $loan->update([
                'total_paid' => round((float) $loan->total_paid + $amount, 2),
                'outstanding_balance' => $newOutstanding,
                'next_due_on' => $nextDue,
                'status' => $newOutstanding <= 0 ? 'closed' : 'active',
            ]);

            $lines = [
                ['account_id' => AccountingService::accountId('1000'), 'debit' => round($amount, 2), 'credit' => 0],
            ];
            if ($principalPaid > 0) {
                $lines[] = ['account_id' => AccountingService::accountId('1100'), 'debit' => 0, 'credit' => $principalPaid];
            }
            if ($interestPaid > 0) {
                $lines[] = ['account_id' => AccountingService::accountId('4000'), 'debit' => 0, 'credit' => $interestPaid];
            }

            AccountingService::postEntry([
                'narration' => 'Loan repayment · '.$loan->loan_no,
                'branch_id' => $loan->branch_id,
                'source_type' => LoanRepayment::class,
                'source_id' => $repayment->id,
            ], $lines, $user);

            ActivityLog::record('loan.repay', 'Repayment of '.money($amount).' on '.$loan->loan_no, $loan, [
                'principal' => $principalPaid,
                'interest' => $interestPaid,
            ]);

            return $repayment;
        });
    }

    /**
     * Build an amortisation schedule.
     *
     * @return array{0: float, 1: list<array{principal: float, interest: float}>}
     */
    public static function buildSchedule(float $principal, float $annualRate, int $termMonths, string $method = 'declining_balance'): array
    {
        $rows = [];
        $totalInterest = 0.0;

        if ($method === 'flat') {
            $totalInterest = round($principal * ($annualRate / 100) * ($termMonths / 12), 2);
            $perPrincipal = round($principal / $termMonths, 2);
            $perInterest = round($totalInterest / $termMonths, 2);

            for ($i = 0; $i < $termMonths; $i++) {
                $rows[] = ['principal' => $perPrincipal, 'interest' => $perInterest];
            }

            return [$totalInterest, $rows];
        }

        // Reducing / declining balance (equal installments).
        $monthlyRate = $annualRate / 100 / 12;

        if ($monthlyRate <= 0) {
            $perPrincipal = round($principal / $termMonths, 2);
            for ($i = 0; $i < $termMonths; $i++) {
                $rows[] = ['principal' => $perPrincipal, 'interest' => 0.0];
            }

            return [0.0, $rows];
        }

        $factor = (1 + $monthlyRate) ** $termMonths;
        $installment = round($principal * $monthlyRate * $factor / ($factor - 1), 2);
        $balance = $principal;

        for ($i = 0; $i < $termMonths; $i++) {
            $interest = round($balance * $monthlyRate, 2);
            $principalPart = round($installment - $interest, 2);

            if ($i === $termMonths - 1) {
                $principalPart = round($balance, 2);
            }

            $balance = round($balance - $principalPart, 2);
            $totalInterest = round($totalInterest + $interest, 2);
            $rows[] = ['principal' => $principalPart, 'interest' => $interest];
        }

        return [$totalInterest, $rows];
    }
}
