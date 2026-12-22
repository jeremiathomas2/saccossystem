<?php

namespace Database\Seeders;

use App\Models\JournalEntry;
use App\Models\Member;
use App\Models\Organization;
use App\Models\SavingsAccount;
use App\Models\SavingsProduct;
use App\Models\SavingsTransaction;
use App\Services\SavingsService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Seeder;

/**
 * Savings and deposit products, member accounts and six months of
 * contribution history so the deposit trend and balances are realistic.
 */
class SavingsSeeder extends Seeder
{
    /** @var array<string, int> */
    protected array $products = [];

    public function run(): void
    {
        Model::unguarded(function () {
            $organization = Organization::current();

            $this->seedProducts($organization?->id);
            $this->seedAccounts();
        });
    }

    protected function seedProducts(?int $organizationId): void
    {
        $definitions = [
            ['code' => 'SAV-ORD', 'name' => 'Ordinary Savings Account', 'type' => 'ordinary', 'interest_rate' => 5, 'interest_method' => 'simple', 'min_balance' => 5000, 'min_deposit' => 1000, 'withdrawal_notice_days' => 0],
            ['code' => 'SAV-TGT', 'name' => 'Target Savings Account', 'type' => 'target', 'interest_rate' => 6, 'interest_method' => 'compound', 'min_balance' => 5000, 'min_deposit' => 10000, 'withdrawal_notice_days' => 0],
            ['code' => 'SAV-FIX', 'name' => 'Fixed Deposit Account', 'type' => 'fixed', 'interest_rate' => 9, 'interest_method' => 'simple', 'min_balance' => 0, 'min_deposit' => 1000000, 'withdrawal_notice_days' => 30],
            ['code' => 'SAV-CMP', 'name' => 'Compulsory Savings Account', 'type' => 'compulsory_deposit', 'interest_rate' => 4, 'interest_method' => 'simple', 'min_balance' => 0, 'min_deposit' => 20000, 'withdrawal_notice_days' => 0],
            ['code' => 'SAV-JNR', 'name' => 'Junior Saver Account', 'type' => 'ordinary', 'interest_rate' => 5, 'interest_method' => 'simple', 'min_balance' => 2000, 'min_deposit' => 500, 'withdrawal_notice_days' => 0],
        ];

        foreach ($definitions as $definition) {
            $product = SavingsProduct::query()->updateOrCreate(
                ['code' => $definition['code']],
                $definition + ['organization_id' => $organizationId, 'status' => 'active'],
            );

            $this->products[$definition['code']] = $product->id;
        }
    }

    protected function seedAccounts(): void
    {
        if (SavingsAccount::query()->exists()) {
            return;
        }

        $members = Member::query()->where('status', 'active')->orderBy('id')->get();

        foreach ($members as $index => $member) {
            $ordinary = $this->account($member, 'SAV-ORD', 30000 + (($index * 17000) % 470000));

            // Spread contributions across the last six months.
            $monthsBack = 6;
            for ($m = $monthsBack; $m >= 1; $m--) {
                if (($index + $m) % 3 === 0) {
                    continue;
                }

                $this->backdate(
                    SavingsService::deposit($ordinary, 20000 + (($index * $m * 3100) % 240000), 'cashier', 'Monthly savings contribution'),
                    now()->subMonthsNoOverflow($m)->addDays($index % 25)->toDateString(),
                );
            }

            if ($index % 7 === 0) {
                SavingsService::withdraw($ordinary, 25000 + (($index * 4200) % 180000), 'cashier', 'Member withdrawal request');
            }

            if ($index % 5 === 0) {
                $target = $this->account($member, 'SAV-TGT', 50000 + (($index * 9000) % 400000));
                $this->backdate(
                    SavingsService::deposit($target, 50000 + (($index * 6000) % 250000), 'mobile_money', 'Target savings top-up'),
                    now()->subMonthsNoOverflow(2)->toDateString(),
                );
            }

            if ($index % 6 === 0) {
                $this->account($member, 'SAV-CMP', 20000 + (($index * 2500) % 60000));
            }

            if ($index % 9 === 0) {
                $this->account($member, 'SAV-FIX', 1000000 + (($index * 250000) % 4000000), 12);
            }

            if ($index % 13 === 0) {
                $this->account($member, 'SAV-JNR', 15000 + (($index * 1800) % 90000));
            }
        }
    }

    /**
     * Open an account with an opening deposit.
     */
    protected function account(Member $member, string $productCode, float $openingDeposit, ?int $termMonths = null): SavingsAccount
    {
        return SavingsService::openAccount(
            $member->id,
            $this->products[$productCode],
            $member->branch_id,
            $openingDeposit,
            $termMonths,
        );
    }

    /**
     * Stamp a savings transaction (and its journal) with a historical date so
     * the deposit trend chart reflects activity across several months.
     */
    protected function backdate(SavingsTransaction $transaction, string $valueDate): void
    {
        $transaction->update(['value_date' => $valueDate]);

        JournalEntry::query()
            ->where('source_type', SavingsTransaction::class)
            ->where('source_id', $transaction->id)
            ->update(['entry_date' => $valueDate]);
    }
}
