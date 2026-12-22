<?php

namespace App\Services;

use App\Models\Member;
use App\Models\SavingsAccount;
use App\Models\SavingsProduct;
use App\Models\SavingsTransaction;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Savings and deposit accounts: opening, contributions and withdrawals.
 * Balances are only ever moved by posting a transaction, so the ledger and
 * the account balance can never diverge.
 */
class SavingsService
{
    public static function openAccount(int $memberId, int $productId, ?int $branchId = null, float $openingDeposit = 0, ?int $termMonths = null): SavingsAccount
    {
        return DB::transaction(function () use ($memberId, $productId, $branchId, $openingDeposit, $termMonths) {
            $product = SavingsProduct::findOrFail($productId);
            $member = Member::findOrFail($memberId);

            $prefix = in_array($product->type, ['fixed', 'compulsory_deposit'], true) ? 'DP' : 'SV';

            $account = SavingsAccount::create([
                'member_id' => $memberId,
                'savings_product_id' => $productId,
                'branch_id' => $branchId ?? $member->branch_id,
                'account_no' => reference(SavingsAccount::class, 'account_no', $prefix, 6),
                'balance' => 0,
                'available_balance' => 0,
                'interest_accrued' => 0,
                'status' => 'active',
                'opened_on' => now()->toDateString(),
                'maturity_on' => $termMonths ? now()->addMonths($termMonths)->toDateString() : null,
            ]);

            if ($openingDeposit > 0) {
                static::deposit($account, $openingDeposit, 'cashier', 'Opening deposit');
            }

            return $account->refresh();
        });
    }

    public static function deposit(SavingsAccount $account, float $amount, string $channel = 'cashier', ?string $narration = null): SavingsTransaction
    {
        if ($amount <= 0) {
            throw new RuntimeException('Deposit amount must be greater than zero.');
        }

        return DB::transaction(function () use ($account, $amount, $channel, $narration) {
            $account->balance = round((float) $account->balance + $amount, 2);
            $account->available_balance = round((float) $account->available_balance + $amount, 2);
            $account->last_transaction_at = now();
            $account->save();

            $transaction = SavingsTransaction::create([
                'savings_account_id' => $account->id,
                'member_id' => $account->member_id,
                'branch_id' => $account->branch_id,
                'reference' => reference(SavingsTransaction::class, 'reference', 'ST', 6),
                'type' => 'deposit',
                'amount' => $amount,
                'balance_after' => $account->balance,
                'channel' => $channel,
                'narration' => $narration ?? 'Cash deposit',
                'status' => 'posted',
                'value_date' => now()->toDateString(),
                'posted_by' => auth()->id(),
            ]);

            AccountingService::postEntry([
                'narration' => 'Savings deposit · '.$account->account_no,
                'branch_id' => $account->branch_id,
                'source_type' => SavingsTransaction::class,
                'source_id' => $transaction->id,
            ], [
                ['account_id' => AccountingService::accountId('1000'), 'debit' => $amount, 'credit' => 0],
                ['account_id' => AccountingService::accountId('2000'), 'debit' => 0, 'credit' => $amount],
            ], auth()->user());

            return $transaction;
        });
    }

    public static function withdraw(SavingsAccount $account, float $amount, string $channel = 'cashier', ?string $narration = null): SavingsTransaction
    {
        if ($amount <= 0) {
            throw new RuntimeException('Withdrawal amount must be greater than zero.');
        }

        if ($amount > (float) $account->available_balance) {
            throw new RuntimeException('Insufficient available balance for this withdrawal.');
        }

        return DB::transaction(function () use ($account, $amount, $channel, $narration) {
            $account->balance = round((float) $account->balance - $amount, 2);
            $account->available_balance = round((float) $account->available_balance - $amount, 2);
            $account->last_transaction_at = now();
            $account->save();

            $transaction = SavingsTransaction::create([
                'savings_account_id' => $account->id,
                'member_id' => $account->member_id,
                'branch_id' => $account->branch_id,
                'reference' => reference(SavingsTransaction::class, 'reference', 'ST', 6),
                'type' => 'withdrawal',
                'amount' => $amount,
                'balance_after' => $account->balance,
                'channel' => $channel,
                'narration' => $narration ?? 'Cash withdrawal',
                'status' => 'posted',
                'value_date' => now()->toDateString(),
                'posted_by' => auth()->id(),
            ]);

            AccountingService::postEntry([
                'narration' => 'Savings withdrawal · '.$account->account_no,
                'branch_id' => $account->branch_id,
                'source_type' => SavingsTransaction::class,
                'source_id' => $transaction->id,
            ], [
                ['account_id' => AccountingService::accountId('2000'), 'debit' => $amount, 'credit' => 0],
                ['account_id' => AccountingService::accountId('1000'), 'debit' => 0, 'credit' => $amount],
            ], auth()->user());

            return $transaction;
        });
    }
}
