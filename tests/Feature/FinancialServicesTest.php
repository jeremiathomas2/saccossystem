<?php

namespace Tests\Feature;

use App\Models\Account;
use App\Models\Loan;
use App\Models\LoanProduct;
use App\Models\Member;
use App\Models\SavingsAccount;
use App\Models\SavingsProduct;
use App\Models\ShareAccount;
use App\Models\ShareProduct;
use App\Services\AccountingService;
use App\Services\CashierService;
use App\Services\LoanService;
use App\Services\SavingsService;
use App\Services\ShareService;
use RuntimeException;
use Tests\Concerns\RefreshesDatabaseOnce;
use Tests\TestCase;

/**
 * Exercises the transaction-safe financial services against the seeded chart
 * of accounts, products and members.
 */
class FinancialServicesTest extends TestCase
{
    use RefreshesDatabaseOnce;

    /* ---------------------------------------------------------------- */
    /* Double-entry accounting                                           */
    /* ---------------------------------------------------------------- */

    public function test_a_balanced_journal_posts_and_moves_account_balances(): void
    {
        $cashBefore = (float) Account::query()->where('code', '1000')->value('balance');
        $savingsBefore = (float) Account::query()->where('code', '2000')->value('balance');

        $entry = AccountingService::postEntry([
            'narration' => 'Test balanced entry',
        ], [
            ['account_id' => AccountingService::accountId('1000'), 'debit' => 5000, 'credit' => 0],
            ['account_id' => AccountingService::accountId('2000'), 'debit' => 0, 'credit' => 5000],
        ], $this->user('accountant'));

        $this->assertSame('posted', $entry->status);
        $this->assertEqualsWithDelta(5000, (float) $entry->total_debit, 0.01);
        $this->assertEqualsWithDelta(5000, (float) $entry->total_credit, 0.01);
        $this->assertCount(2, $entry->lines);

        $this->assertEqualsWithDelta($cashBefore + 5000, (float) Account::query()->where('code', '1000')->value('balance'), 0.01);
        $this->assertEqualsWithDelta($savingsBefore + 5000, (float) Account::query()->where('code', '2000')->value('balance'), 0.01);
    }

    public function test_an_unbalanced_journal_is_rejected(): void
    {
        $this->expectException(RuntimeException::class);

        AccountingService::postEntry(['narration' => 'Unbalanced'], [
            ['account_id' => AccountingService::accountId('1000'), 'debit' => 100, 'credit' => 0],
            ['account_id' => AccountingService::accountId('2000'), 'debit' => 0, 'credit' => 40],
        ]);
    }

    public function test_a_journal_without_value_is_rejected(): void
    {
        $this->expectException(RuntimeException::class);

        AccountingService::postEntry(['narration' => 'Empty'], [
            ['account_id' => AccountingService::accountId('1000'), 'debit' => 0, 'credit' => 0],
        ]);
    }

    public function test_a_posted_journal_can_be_reversed(): void
    {
        $cashBefore = (float) Account::query()->where('code', '1000')->value('balance');

        $entry = AccountingService::postEntry(['narration' => 'To be reversed'], [
            ['account_id' => AccountingService::accountId('1000'), 'debit' => 2500, 'credit' => 0],
            ['account_id' => AccountingService::accountId('2000'), 'debit' => 0, 'credit' => 2500],
        ], $this->user('accountant'));

        $reversal = AccountingService::reverse($entry, $this->user('accountant'), 'error correction');

        $entry->refresh();

        $this->assertSame('reversed', $entry->status);
        $this->assertSame('posted', $reversal->status);
        $this->assertEqualsWithDelta(2500, (float) $reversal->total_debit, 0.01);

        // Balances return to their pre-entry position.
        $this->assertEqualsWithDelta($cashBefore, (float) Account::query()->where('code', '1000')->value('balance'), 0.01);
    }

    public function test_an_unposted_journal_cannot_be_reversed(): void
    {
        $entry = AccountingService::postEntry(['narration' => 'Draft entry'], [
            ['account_id' => AccountingService::accountId('1000'), 'debit' => 100, 'credit' => 0],
            ['account_id' => AccountingService::accountId('2000'), 'debit' => 0, 'credit' => 100],
        ], $this->user('accountant'), 'draft');

        $this->expectException(RuntimeException::class);

        AccountingService::reverse($entry, $this->user('accountant'));
    }

    /* ---------------------------------------------------------------- */
    /* Savings and deposits                                              */
    /* ---------------------------------------------------------------- */

    public function test_a_savings_account_can_be_opened_and_transacted(): void
    {
        $member = Member::query()->firstOrFail();
        $product = SavingsProduct::query()->firstOrFail();

        $account = SavingsService::openAccount($member->id, $product->id, $member->branch_id, 10000);

        $this->assertEqualsWithDelta(10000, (float) $account->balance, 0.01);
        $this->assertEqualsWithDelta(10000, (float) $account->available_balance, 0.01);

        SavingsService::deposit($account, 5000);
        $account->refresh();
        $this->assertEqualsWithDelta(15000, (float) $account->balance, 0.01);

        SavingsService::withdraw($account, 4000);
        $account->refresh();
        $this->assertEqualsWithDelta(11000, (float) $account->balance, 0.01);
    }

    public function test_a_withdrawal_beyond_the_available_balance_is_rejected(): void
    {
        $member = Member::query()->firstOrFail();
        $product = SavingsProduct::query()->firstOrFail();

        $account = SavingsService::openAccount($member->id, $product->id, $member->branch_id, 1000);

        $this->expectException(RuntimeException::class);

        SavingsService::withdraw($account, 2500);
    }

    public function test_a_deposit_must_be_positive(): void
    {
        $member = Member::query()->firstOrFail();
        $product = SavingsProduct::query()->firstOrFail();
        $account = SavingsService::openAccount($member->id, $product->id, $member->branch_id, 1000);

        $this->expectException(RuntimeException::class);

        SavingsService::deposit($account, 0);
    }

    /* ---------------------------------------------------------------- */
    /* Loan lifecycle                                                    */
    /* ---------------------------------------------------------------- */

    public function test_a_loan_moves_through_its_full_lifecycle(): void
    {
        $admin = $this->user('superadmin');
        $member = Member::query()->firstOrFail();
        $product = LoanProduct::query()->firstOrFail();
        $principal = $this->representativePrincipal($product);

        $loan = LoanService::apply($admin, [
            'loan_product_id' => $product->id,
            'member_id' => $member->id,
            'principal' => $principal,
            'term_months' => 12,
        ]);

        $this->assertSame('submitted', $loan->status);
        $this->assertGreaterThan(0, $loan->schedules()->count());

        $loan = LoanService::approve($loan, $admin, $principal);
        $this->assertSame('approved', $loan->status);

        $loan = LoanService::disburse($loan, $admin);
        $this->assertSame('disbursed', $loan->status);
        $this->assertEqualsWithDelta($principal, (float) $loan->outstanding_balance, 0.01);

        $installment = (float) $loan->schedules()->orderBy('installment_no')->value('total_due');
        $repayment = LoanService::repay($loan, $admin, $installment);

        $this->assertEqualsWithDelta($installment, (float) $repayment->amount, 0.01);

        $loan->refresh();
        $this->assertLessThan($principal, (float) $loan->outstanding_balance);
    }

    public function test_a_loan_cannot_be_disbursed_before_approval(): void
    {
        $admin = $this->user('superadmin');
        $member = Member::query()->firstOrFail();
        $product = LoanProduct::query()->firstOrFail();

        $loan = LoanService::apply($admin, [
            'loan_product_id' => $product->id,
            'member_id' => $member->id,
            'principal' => $this->representativePrincipal($product),
            'term_months' => 12,
        ]);

        $this->expectException(RuntimeException::class);

        LoanService::disburse($loan, $admin);
    }

    public function test_a_loan_below_the_product_minimum_is_rejected(): void
    {
        $product = LoanProduct::query()->where('min_amount', '>', 0)->first();

        if (! $product) {
            $this->markTestSkipped('No loan product defines a minimum amount.');
        }

        $this->expectException(RuntimeException::class);

        LoanService::apply($this->user('superadmin'), [
            'loan_product_id' => $product->id,
            'member_id' => Member::query()->value('id'),
            'principal' => 1,
            'term_months' => 12,
        ]);
    }

    public function test_an_amortisation_schedule_repays_the_principal_in_full(): void
    {
        [$interest, $rows] = LoanService::buildSchedule(100000, 18, 12, 'declining_balance');

        $this->assertGreaterThan(0, $interest);
        $this->assertCount(12, $rows);

        $principalSum = array_sum(array_map(fn (array $row) => $row['principal'], $rows));
        $this->assertEqualsWithDelta(100000, $principalSum, 1.0);
    }

    /* ---------------------------------------------------------------- */
    /* Share capital                                                     */
    /* ---------------------------------------------------------------- */

    public function test_a_share_purchase_increases_the_member_holding(): void
    {
        $member = Member::query()->firstOrFail();
        $product = ShareProduct::query()->firstOrFail();

        $existing = ShareAccount::query()
            ->where('member_id', $member->id)
            ->where('share_product_id', $product->id)
            ->first();

        $before = $existing ? (int) $existing->shares : 0;

        $account = ShareService::purchase($member->id, $product->id, 10);

        $this->assertSame($before + 10, (int) $account->shares);
        $this->assertEqualsWithDelta(($before + 10) * (float) $product->share_value, (float) $account->balance, 0.05);
    }

    public function test_a_share_purchase_must_be_positive(): void
    {
        $this->expectException(RuntimeException::class);

        ShareService::purchase(
            Member::query()->value('id'),
            ShareProduct::query()->value('id'),
            0,
        );
    }

    /* ---------------------------------------------------------------- */
    /* Cashier / teller sessions                                         */
    /* ---------------------------------------------------------------- */

    public function test_a_teller_session_can_be_opened_transacted_and_closed(): void
    {
        $user = $this->user('accountant');

        $shift = CashierService::openShift($user, (int) $user->branch_id, 200000);
        $this->assertSame('open', $shift->status);
        $this->assertEqualsWithDelta(200000, (float) $shift->expected_cash, 0.01);

        CashierService::record($shift, [
            'type' => 'deposit',
            'direction' => 'in',
            'amount' => 50000,
        ]);

        $shift->refresh();
        $this->assertEqualsWithDelta(250000, (float) $shift->expected_cash, 0.01);

        $closed = CashierService::closeShift($shift, $user, (float) $shift->expected_cash - 1000, 'till short');

        $this->assertSame('closed', $closed->status);
        $this->assertEqualsWithDelta(-1000, (float) $closed->variance, 0.01);
    }

    public function test_a_user_cannot_open_two_sessions_at_once(): void
    {
        $user = $this->user('superadmin');

        CashierService::openShift($user, (int) $user->branch_id, 100000);

        $this->expectException(RuntimeException::class);

        CashierService::openShift($user, (int) $user->branch_id, 100000);
    }

    /**
     * Pick a principal that sits inside the product's configured limits.
     */
    protected function representativePrincipal(LoanProduct $product): float
    {
        $principal = (float) $product->min_amount > 0 ? (float) $product->min_amount : 100000.0;

        if ((float) $product->max_amount > 0) {
            $principal = min($principal, (float) $product->max_amount);
        }

        return $principal;
    }
}
