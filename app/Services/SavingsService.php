<?php

namespace App\Services;

use App\Models\Member;
use App\Models\SavingsAccount;
use App\Models\SavingsProduct;
use App\Models\SavingsTransaction;
use App\Models\User;
use Carbon\Carbon;
use Carbon\CarbonInterface;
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
                'posted_by' => static::actor()?->id,
            ]);

            AccountingService::postEntry([
                'narration' => 'Savings deposit · '.$account->account_no,
                'branch_id' => $account->branch_id,
                'source_type' => SavingsTransaction::class,
                'source_id' => $transaction->id,
            ], [
                ['account_id' => AccountingService::accountId('1000'), 'debit' => $amount, 'credit' => 0],
                ['account_id' => AccountingService::accountId('2000'), 'debit' => 0, 'credit' => $amount],
            ], static::actor());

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
                'posted_by' => static::actor()?->id,
            ]);

            AccountingService::postEntry([
                'narration' => 'Savings withdrawal · '.$account->account_no,
                'branch_id' => $account->branch_id,
                'source_type' => SavingsTransaction::class,
                'source_id' => $transaction->id,
            ], [
                ['account_id' => AccountingService::accountId('2000'), 'debit' => $amount, 'credit' => 0],
                ['account_id' => AccountingService::accountId('1000'), 'debit' => 0, 'credit' => $amount],
            ], static::actor());

            return $transaction;
        });
    }

    /**
     * The staff user behind the current request, or null when the action was
     * initiated by a member on the `members` guard.
     */
    protected static function actor(): ?User
    {
        $user = auth()->user();

        return $user instanceof User ? $user : null;
    }

    /**
     * Estimate the interest a savings account has earned to date, using the
     * product's configured annual rate and interest method. Balances are
     * reconstructed from posted transactions so deposits and withdrawals are
     * weighted by the days they were actually held; accrual stops at the
     * account maturity date for term products.
     *
     * @return array{projected: float, days: int, rate: float, method: string}
     */
    public static function interestProjection(SavingsAccount $account, ?CarbonInterface $asOf = null): array
    {
        $product = $account->product;
        $rate = (float) ($product?->interest_rate ?? 0);
        $method = $product?->interest_method ?: 'simple';

        $asOf = ($asOf ? Carbon::parse($asOf) : now())->startOfDay();
        if ($account->maturity_on && $asOf->gt($account->maturity_on)) {
            $asOf = $account->maturity_on->copy()->startOfDay();
        }

        $result = ['projected' => 0.0, 'days' => 0, 'rate' => $rate, 'method' => $method];

        if ($rate <= 0) {
            return $result;
        }

        // Closing balance per value date — the last transaction of a day wins.
        $balances = $account->transactions()
            ->where('status', 'posted')
            ->whereNull('reversed_at')
            ->orderBy('value_date')
            ->orderBy('id')
            ->get(['value_date', 'balance_after', 'created_at'])
            ->groupBy(fn (SavingsTransaction $tx) => $tx->value_date?->toDateString() ?? $tx->created_at?->toDateString())
            ->map(fn ($group) => (float) $group->last()->balance_after)
            ->sortKeys();

        // Accounts holding a balance without any posted transaction still
        // accrue from the opening date on their current balance.
        if ($balances->isEmpty() && (float) $account->balance > 0 && $account->opened_on) {
            $balances = collect([$account->opened_on->toDateString() => (float) $account->balance]);
        }

        $dailyRate = $rate / 100 / 365;
        $compound = $method === 'compound';
        $balance = 0.0;
        $interest = 0.0;
        $days = 0;
        $cursor = null;

        foreach ($balances as $date => $dayBalance) {
            $date = Carbon::parse($date)->startOfDay();
            $cursor ??= $date;

            $elapsed = $cursor->diffInDays($date, false);
            if ($elapsed > 0 && $balance > 0) {
                $interest += static::accrueInterest($balance, (int) $elapsed, $dailyRate, $compound);
                $days += (int) $elapsed;
            }

            $balance = $dayBalance;
            $cursor = $date;
        }

        if ($cursor !== null && $cursor->lt($asOf) && $balance > 0) {
            $elapsed = (int) $cursor->diffInDays($asOf, false);
            $interest += static::accrueInterest($balance, $elapsed, $dailyRate, $compound);
            $days += $elapsed;
        }

        $result['projected'] = round($interest, 2);
        $result['days'] = $days;

        return $result;
    }

    /**
     * Month-end balances across all of a member's savings accounts for the
     * trailing `$months` months, for trend charts.
     *
     * @return array{labels: array<int, string>, values: array<int, float>}
     */
    public static function balanceSnapshots(Member $member, int $months = 12): array
    {
        $accountIds = $member->savingsAccounts()->pluck('id');

        if ($accountIds->isEmpty()) {
            return ['labels' => [], 'values' => []];
        }

        // Per-account map of value date => closing balance.
        $maps = SavingsTransaction::query()
            ->whereIn('savings_account_id', $accountIds)
            ->where('status', 'posted')
            ->whereNull('reversed_at')
            ->orderBy('value_date')
            ->orderBy('id')
            ->get(['savings_account_id', 'value_date', 'balance_after', 'created_at'])
            ->groupBy('savings_account_id')
            ->map(fn ($group) => $group
                ->groupBy(fn (SavingsTransaction $tx) => $tx->value_date?->toDateString() ?? $tx->created_at?->toDateString())
                ->map(fn ($day) => (float) $day->last()->balance_after)
                ->sortKeys());

        $labels = [];
        $values = [];

        for ($i = $months - 1; $i >= 0; $i--) {
            $end = now()->startOfMonth()->subMonths($i)->endOfMonth()->toDateString();
            $total = 0.0;

            foreach ($maps as $map) {
                $balance = $map->keys()->filter(fn ($d) => $d <= $end)->last();
                if ($balance !== null) {
                    $total += (float) $map[$balance];
                }
            }

            $labels[] = Carbon::parse($end)->format('M Y');
            $values[] = round($total, 2);
        }

        return ['labels' => $labels, 'values' => $values];
    }

    /**
     * @param  bool  $compound  Compound accrues daily on the running balance.
     */
    protected static function accrueInterest(float $balance, int $days, float $dailyRate, bool $compound): float
    {
        if ($days <= 0 || $balance <= 0) {
            return 0.0;
        }

        return $compound
            ? $balance * (pow(1 + $dailyRate, $days) - 1)
            : $balance * $dailyRate * $days;
    }
}
