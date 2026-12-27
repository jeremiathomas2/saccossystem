<?php

namespace Tests\Feature;

use App\Models\Budget;
use App\Models\CashierShift;
use App\Models\JournalEntry;
use App\Models\Loan;
use App\Models\Member;
use App\Models\SavingsAccount;
use App\Models\SavingsTransaction;
use App\Models\User;
use Tests\Concerns\RefreshesDatabaseOnce;
use Tests\TestCase;

class ModuleCrudTest extends TestCase
{
    use RefreshesDatabaseOnce;

    public function test_edit_page_renders_only_for_opted_in_modules(): void
    {
        $admin = $this->user('superadmin');
        $budget = Budget::query()->where('status', 'draft')->firstOrFail();

        $this->actingAs($admin)
            ->get(route('modules.edit', ['budget', $budget->id]))
            ->assertOk()
            ->assertSee('Edit Prepare budget');

        // Loans and accounting are financial records: no generic edit form.
        $loan = Loan::query()->firstOrFail();
        $entry = JournalEntry::query()->firstOrFail();

        $this->actingAs($admin)->get(route('modules.edit', ['loans', $loan->id]))->assertNotFound();
        $this->actingAs($admin)->get(route('modules.edit', ['accounting', $entry->id]))->assertNotFound();
    }

    public function test_update_changes_fillable_fields_but_respects_update_exclude(): void
    {
        $admin = $this->user('superadmin');
        $budget = Budget::query()->where('status', 'draft')->firstOrFail();

        $this->actingAs($admin)->put(route('modules.update', ['budget', $budget->id]), [
            'name' => 'Updated Budget Name',
            'financial_year' => '2027',
            'total_amount' => '95000000',
            'status' => 'approved',
            'notes' => 'Revised notes',
        ])->assertRedirect(route('modules.index', 'budget'));

        $budget->refresh();
        $this->assertSame('Updated Budget Name', $budget->name);
        $this->assertSame('2027', (string) $budget->financial_year);
        $this->assertSame('draft', $budget->status);
    }

    public function test_destroy_only_allows_records_the_module_permits(): void
    {
        $admin = $this->user('superadmin');
        $draft = Budget::query()->where('status', 'draft')->firstOrFail();
        $approved = Budget::query()->where('status', 'approved')->firstOrFail();

        $this->actingAs($admin)
            ->delete(route('modules.destroy', ['budget', $approved->id]))
            ->assertSessionHasErrors('form');
        $this->assertNotNull(Budget::find($approved->id));

        $this->actingAs($admin)
            ->delete(route('modules.destroy', ['budget', $draft->id]))
            ->assertRedirect(route('modules.index', 'budget'));
        $this->assertNull(Budget::find($draft->id));
    }

    public function test_manage_actions_require_their_permission(): void
    {
        $cashier = $this->user('cashier');
        $member = Member::query()->firstOrFail();
        $loan = Loan::query()->where('status', 'active')->firstOrFail();
        $creditManager = $this->user('creditmanager');

        // Cashier has member.view but not member.update.
        $this->actingAs($cashier)
            ->put(route('modules.update', ['members', $member->id]), ['first_name' => 'Changed'])
            ->assertForbidden();

        // Credit manager can view loans but cannot post repayments.
        $this->actingAs($creditManager)
            ->post(route('modules.action', ['loans', $loan->id, 'repay']), ['amount' => 1000])
            ->assertForbidden();
    }

    public function test_loan_lifecycle_actions_run_through_the_service(): void
    {
        $admin = $this->user('superadmin');
        $loan = Loan::query()->where('status', 'submitted')->firstOrFail();
        $principal = (float) $loan->principal;

        $this->actingAs($admin)->post(route('modules.action', ['loans', $loan->id, 'decision']), [
            'approved_amount' => (string) $principal,
            'decision' => 'approved',
            'comments' => 'Looks good',
        ])->assertRedirect(route('modules.index', 'loans'));

        $this->assertSame('approved', $loan->fresh()->status);

        $this->actingAs($admin)->post(route('modules.action', ['loans', $loan->id, 'disburse']))
            ->assertRedirect(route('modules.index', 'loans'));

        $this->assertSame('disbursed', $loan->fresh()->status);

        $this->actingAs($admin)->post(route('modules.action', ['loans', $loan->id, 'repay']), [
            'amount' => '50000',
            'channel' => 'cashier',
        ])->assertRedirect(route('modules.index', 'loans'));

        $this->assertDatabaseHas('loan_repayments', ['loan_id' => $loan->id, 'amount' => 50000]);
        $this->assertLessThan($principal, (float) $loan->fresh()->outstanding_balance);
    }

    public function test_savings_deposit_and_withdraw_actions_update_the_balance(): void
    {
        $admin = $this->user('superadmin');
        $account = SavingsAccount::query()->where('status', 'active')->firstOrFail();
        $balance = (float) $account->balance;
        $transactions = SavingsTransaction::where('savings_account_id', $account->id)->count();

        $this->actingAs($admin)->post(route('modules.action', ['savings', $account->id, 'deposit']), [
            'amount' => '10000',
        ])->assertRedirect(route('modules.index', 'savings'));

        $this->actingAs($admin)->post(route('modules.action', ['savings', $account->id, 'withdraw']), [
            'amount' => '4000',
        ])->assertRedirect(route('modules.index', 'savings'));

        $this->assertSame($balance + 6000, (float) $account->fresh()->balance);
        $this->assertSame($transactions + 2, SavingsTransaction::where('savings_account_id', $account->id)->count());
    }

    public function test_journal_reverse_and_cashier_close_actions(): void
    {
        $admin = $this->user('superadmin');
        $entry = JournalEntry::query()->where('status', 'posted')->firstOrFail();
        $shift = CashierShift::query()->where('status', 'open')->firstOrFail();

        $this->actingAs($admin)->post(route('modules.action', ['accounting', $entry->id, 'reverse']))
            ->assertRedirect(route('modules.index', 'accounting'));
        $this->assertSame('reversed', $entry->fresh()->status);

        $this->actingAs($admin)->post(route('modules.action', ['cashier', $shift->id, 'close']), [
            'counted_cash' => (string) $shift->expected_cash,
        ])->assertRedirect(route('modules.index', 'cashier'));

        $shift->refresh();
        $this->assertSame('closed', $shift->status);
        $this->assertSame('0.00', (string) $shift->variance);
    }

    public function test_record_pages_render_the_shared_action_bar(): void
    {
        $admin = $this->user('superadmin');
        $loan = Loan::query()->where('status', 'submitted')->firstOrFail();
        $user = User::query()->where('username', '!=', 'superadmin')->firstOrFail();

        $this->actingAs($admin)
            ->get(route('modules.show', ['loans', $loan->id]))
            ->assertOk()
            ->assertSee('Copy reference')
            ->assertSee('Print')
            ->assertSee('Credit decision');

        $this->actingAs($admin)
            ->get(route('modules.show', ['users', $user->id]))
            ->assertOk()
            ->assertSee('Copy reference')
            ->assertSee('Print');
    }

    public function test_actions_respect_visibility_and_reject_unknown_keys(): void
    {
        $admin = $this->user('superadmin');
        $closedLoan = Loan::query()->where('status', 'closed')->firstOrFail();
        $loan = Loan::query()->firstOrFail();

        // Repayment is not offered on a closed loan.
        $this->actingAs($admin)
            ->post(route('modules.action', ['loans', $closedLoan->id, 'repay']), ['amount' => 1000])
            ->assertNotFound();

        $this->actingAs($admin)
            ->post(route('modules.action', ['loans', $loan->id, 'bogus']))
            ->assertNotFound();
    }
}
