<?php

namespace App\Services;

use App\Models\ActivityLog;
use App\Models\CashierShift;
use App\Models\CashTransaction;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Teller sessions and the cash drawer. A session cannot be duplicated while
 * one is open, and cash movements always roll up into the session totals so
 * the drawer can be reconciled at close.
 */
class CashierService
{
    /**
     * Open a new teller session for the given user and branch.
     */
    public static function openShift(User $user, int $branchId, float $openingBalance): CashierShift
    {
        if ($openingBalance < 0) {
            throw new RuntimeException('Opening cash cannot be negative.');
        }

        $existing = CashierShift::query()
            ->where('user_id', $user->id)
            ->where('status', 'open')
            ->first();

        if ($existing) {
            throw new RuntimeException('You already have an open teller session ('.$existing->shift_no.'). Close it before opening a new one.');
        }

        return DB::transaction(function () use ($user, $branchId, $openingBalance) {
            $shift = CashierShift::create([
                'shift_no' => reference(CashierShift::class, 'shift_no', 'CS', 6),
                'user_id' => $user->id,
                'branch_id' => $branchId,
                'opening_balance' => round($openingBalance, 2),
                'expected_cash' => round($openingBalance, 2),
                'status' => 'open',
                'opened_at' => now(),
            ]);

            ActivityLog::record('cashier.open', 'Opened teller session '.$shift->shift_no, $shift, [
                'opening_balance' => $openingBalance,
            ]);

            return $shift;
        });
    }

    /**
     * Record a cash movement within a session and roll it into the totals.
     */
    public static function record(CashierShift $shift, array $data): CashTransaction
    {
        if ($shift->status !== 'open') {
            throw new RuntimeException('This teller session is closed.');
        }

        $amount = round((float) $data['amount'], 2);
        if ($amount <= 0) {
            throw new RuntimeException('Transaction amount must be greater than zero.');
        }

        return DB::transaction(function () use ($shift, $data, $amount) {
            $direction = $data['direction'] ?? 'in';
            $signed = $direction === 'out' ? -$amount : $amount;

            $transaction = CashTransaction::create([
                'cashier_shift_id' => $shift->id,
                'branch_id' => $shift->branch_id,
                'user_id' => $shift->user_id,
                'member_id' => $data['member_id'] ?? null,
                'reference' => reference(CashTransaction::class, 'reference', 'CT', 6),
                'type' => $data['type'] ?? 'miscellaneous',
                'direction' => $direction,
                'amount' => $amount,
                'balance_after' => round((float) $shift->expected_cash + $signed, 2),
                'channel' => $data['channel'] ?? 'cash',
                'source_type' => $data['source_type'] ?? null,
                'source_id' => $data['source_id'] ?? null,
                'narration' => $data['narration'] ?? null,
                'status' => 'posted',
                'transacted_at' => now(),
            ]);

            $totals = ['expected_cash' => round((float) $shift->expected_cash + $signed, 2)];

            match ($data['type'] ?? '') {
                'deposit' => $totals['deposits_total'] = round((float) $shift->deposits_total + $amount, 2),
                'withdrawal' => $totals['withdrawals_total'] = round((float) $shift->withdrawals_total + $amount, 2),
                'loan_repayment' => $totals['repayments_total'] = round((float) $shift->repayments_total + $amount, 2),
                'loan_disbursement' => $totals['disbursements_total'] = round((float) $shift->disbursements_total + $amount, 2),
                default => null,
            };

            $shift->update($totals);

            return $transaction;
        });
    }

    /**
     * Close a session, compare counted cash against expected and record the variance.
     */
    public static function closeShift(CashierShift $shift, User $user, float $countedCash, ?string $notes = null): CashierShift
    {
        if ($shift->status !== 'open') {
            throw new RuntimeException('This teller session is already closed.');
        }

        if ($countedCash < 0) {
            throw new RuntimeException('Counted cash cannot be negative.');
        }

        return DB::transaction(function () use ($shift, $user, $countedCash, $notes) {
            $variance = round($countedCash - (float) $shift->expected_cash, 2);

            $shift->update([
                'counted_cash' => round($countedCash, 2),
                'variance' => $variance,
                'status' => 'closed',
                'closed_at' => now(),
                'closed_by' => $user->id,
                'notes' => $notes,
            ]);

            ActivityLog::record('cashier.close', 'Closed teller session '.$shift->shift_no, $shift, [
                'counted_cash' => $countedCash,
                'variance' => $variance,
            ]);

            return $shift->refresh();
        });
    }
}
