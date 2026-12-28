<?php

namespace App\Services;

use App\Models\Member;
use App\Models\ShareAccount;
use App\Models\ShareProduct;
use App\Models\ShareTransaction;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Share capital: purchases, transfers and dividend allocation.
 */
class ShareService
{
    /**
     * Record a share purchase for a member, creating the share account when needed.
     */
    public static function purchase(int $memberId, int $productId, int $shares, ?float $unitPrice = null, string $channel = 'cashier'): ShareAccount
    {
        if ($shares <= 0) {
            throw new RuntimeException('Number of shares must be greater than zero.');
        }

        return DB::transaction(function () use ($memberId, $productId, $shares, $unitPrice, $channel) {
            $product = ShareProduct::findOrFail($productId);
            $member = Member::findOrFail($memberId);

            $price = $unitPrice ?? (float) $product->share_value;
            $amount = round($shares * $price, 2);

            /** @var ShareAccount $account */
            $account = ShareAccount::query()->firstOrCreate(
                ['member_id' => $memberId, 'share_product_id' => $productId],
                [
                    'account_no' => reference(ShareAccount::class, 'account_no', 'SH', 6),
                    'shares' => 0,
                    'balance' => 0,
                    'status' => 'active',
                    'opened_on' => now()->toDateString(),
                ],
            );

            $account->shares = (int) $account->shares + $shares;
            $account->balance = round((float) $account->balance + $amount, 2);
            $account->save();

            ShareTransaction::create([
                'share_account_id' => $account->id,
                'member_id' => $memberId,
                'reference' => reference(ShareTransaction::class, 'reference', 'SHT', 6),
                'type' => 'purchase',
                'shares' => $shares,
                'amount' => $amount,
                'shares_after' => $account->shares,
                'balance_after' => $account->balance,
                'narration' => 'Share purchase of '.$shares.' shares'.($channel !== 'cashier' ? ' via '.$channel : ''),
                'status' => 'posted',
                'transacted_on' => now()->toDateString(),
                'created_by' => static::actor()?->id,
            ]);

            AccountingService::postEntry([
                'narration' => 'Share purchase · '.$account->account_no.' · '.$member->full_name,
                'source_type' => ShareAccount::class,
                'source_id' => $account->id,
            ], [
                ['account_id' => AccountingService::accountId('1000'), 'debit' => $amount, 'credit' => 0],
                ['account_id' => AccountingService::accountId('2100'), 'debit' => 0, 'credit' => $amount],
            ], static::actor());

            return $account->refresh();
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
     * Month-end share capital across all of a member's share accounts for the
     * trailing `$months` months, reconstructed from posted transactions.
     *
     * @return array{labels: array<int, string>, values: array<int, float>}
     */
    public static function capitalSnapshots(Member $member, int $months = 12): array
    {
        $accountIds = $member->shareAccounts()->pluck('id');

        if ($accountIds->isEmpty()) {
            return ['labels' => [], 'values' => []];
        }

        $maps = ShareTransaction::query()
            ->whereIn('share_account_id', $accountIds)
            ->where('status', 'posted')
            ->orderBy('transacted_on')
            ->orderBy('id')
            ->get(['share_account_id', 'transacted_on', 'balance_after'])
            ->groupBy('share_account_id')
            ->map(fn ($group) => $group
                ->groupBy(fn (ShareTransaction $tx) => $tx->transacted_on?->toDateString() ?? $tx->created_at?->toDateString())
                ->map(fn ($day) => (float) $day->last()->balance_after)
                ->sortKeys());

        $labels = [];
        $values = [];

        for ($i = $months - 1; $i >= 0; $i--) {
            $end = now()->startOfMonth()->subMonths($i)->endOfMonth()->toDateString();
            $total = 0.0;

            foreach ($maps as $map) {
                $date = $map->keys()->filter(fn ($d) => $d <= $end)->last();
                if ($date !== null) {
                    $total += (float) $map[$date];
                }
            }

            $labels[] = Carbon::parse($end)->format('M Y');
            $values[] = round($total, 2);
        }

        return ['labels' => $labels, 'values' => $values];
    }
}
