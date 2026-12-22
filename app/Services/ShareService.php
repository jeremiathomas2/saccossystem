<?php

namespace App\Services;

use App\Models\Member;
use App\Models\ShareAccount;
use App\Models\ShareProduct;
use App\Models\ShareTransaction;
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

        return DB::transaction(function () use ($memberId, $productId, $shares, $unitPrice) {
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
                'narration' => 'Share purchase of '.$shares.' shares',
                'status' => 'posted',
                'transacted_on' => now()->toDateString(),
                'created_by' => auth()->id(),
            ]);

            AccountingService::postEntry([
                'narration' => 'Share purchase · '.$account->account_no.' · '.$member->full_name,
                'source_type' => ShareAccount::class,
                'source_id' => $account->id,
            ], [
                ['account_id' => AccountingService::accountId('1000'), 'debit' => $amount, 'credit' => 0],
                ['account_id' => AccountingService::accountId('2100'), 'debit' => 0, 'credit' => $amount],
            ], auth()->user());

            return $account->refresh();
        });
    }
}
