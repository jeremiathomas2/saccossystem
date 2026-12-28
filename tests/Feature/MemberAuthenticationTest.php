<?php

namespace Tests\Feature;

use App\Models\Loan;
use App\Models\LoanProduct;
use App\Models\Member;
use App\Models\NextOfKin;
use App\Models\SavingsAccount;
use App\Models\SavingsProduct;
use App\Models\SavingsTransaction;
use App\Models\ShareProduct;
use App\Services\SavingsService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\RefreshesDatabaseOnce;
use Tests\TestCase;

class MemberAuthenticationTest extends TestCase
{
    use RefreshesDatabaseOnce;

    protected function activeMember(): Member
    {
        return Member::query()->where('status', 'active')->firstOrFail();
    }

    protected function memberWithPin(string $pin = '1234'): Member
    {
        $member = $this->activeMember();
        $member->forceFill(['mobile_pin' => $pin])->save();

        return $member->fresh();
    }

    public function test_the_activation_page_is_visible_to_guests(): void
    {
        $this->get('/activate')->assertOk()->assertSee('Activate your account');
    }

    public function test_a_member_can_activate_their_account(): void
    {
        $member = $this->activeMember();

        $response = $this->post('/activate', [
            'member_no' => $member->member_no,
            'phone' => $member->phone,
            'pin' => '2468',
            'pin_confirmation' => '2468',
        ]);

        $response->assertRedirect(route('member.dashboard'));
        $this->assertAuthenticatedAs($member, 'members');
        $this->assertNotNull($member->fresh()->mobile_pin);
        $this->assertNotNull($member->fresh()->mobile_pin_set_at);
    }

    public function test_activation_rejects_an_unknown_member_number(): void
    {
        $response = $this->from('/activate')->post('/activate', [
            'member_no' => 'SC-99999',
            'phone' => '+255 700 000 000',
            'pin' => '2468',
            'pin_confirmation' => '2468',
        ]);

        $response->assertSessionHasErrors('member_no');
        $this->assertGuest('members');
    }

    public function test_activation_rejects_a_mismatched_phone_number(): void
    {
        $member = $this->activeMember();

        $response = $this->from('/activate')->post('/activate', [
            'member_no' => $member->member_no,
            'phone' => '+255 799 999 999',
            'pin' => '2468',
            'pin_confirmation' => '2468',
        ]);

        $response->assertSessionHasErrors('phone');
        $this->assertGuest('members');
        $this->assertNull($member->fresh()->mobile_pin);
    }

    public function test_activation_requires_matching_pin_confirmation(): void
    {
        $member = $this->activeMember();

        $response = $this->from('/activate')->post('/activate', [
            'member_no' => $member->member_no,
            'phone' => $member->phone,
            'pin' => '2468',
            'pin_confirmation' => '1357',
        ]);

        $response->assertSessionHasErrors('pin_confirmation');
        $this->assertGuest('members');
    }

    public function test_a_member_can_sign_in_with_member_number_and_pin(): void
    {
        $member = $this->memberWithPin('4821');

        $response = $this->post('/login', [
            'account_type' => 'member',
            'member_no' => $member->member_no,
            'pin' => '4821',
        ]);

        $response->assertRedirect(route('member.dashboard'));
        $this->assertAuthenticatedAs($member, 'members');
        $this->assertDatabaseHas('login_histories', [
            'username' => 'member:'.$member->member_no,
            'status' => 'success',
        ]);
    }

    public function test_member_login_rejects_an_incorrect_pin(): void
    {
        $member = $this->memberWithPin('4821');

        $response = $this->from('/login')->post('/login', [
            'account_type' => 'member',
            'member_no' => $member->member_no,
            'pin' => '0000',
        ]);

        $response->assertSessionHasErrors('member_no');
        $this->assertGuest('members');
        $this->assertDatabaseHas('login_histories', [
            'username' => 'member:'.$member->member_no,
            'status' => 'failed',
        ]);
    }

    public function test_member_login_rejects_an_unknown_member_number(): void
    {
        $response = $this->from('/login')->post('/login', [
            'account_type' => 'member',
            'member_no' => 'SC-99999',
            'pin' => '4821',
        ]);

        $response->assertSessionHasErrors('member_no');
        $this->assertGuest('members');
    }

    public function test_member_login_asks_unactivated_members_to_activate(): void
    {
        $member = Member::query()->where('status', 'active')->whereNull('mobile_pin')->firstOrFail();

        $response = $this->from('/login')->post('/login', [
            'account_type' => 'member',
            'member_no' => $member->member_no,
            'pin' => '4821',
        ]);

        $response->assertSessionHasErrors('member_no');
        $this->assertStringContainsString(
            'not been activated',
            session('errors')->first('member_no')
        );
        $this->assertGuest('members');
    }

    public function test_member_login_rejects_inactive_memberships(): void
    {
        $member = Member::query()->where('status', 'suspended')->firstOrFail();
        $member->forceFill(['mobile_pin' => '4821'])->save();

        $response = $this->from('/login')->post('/login', [
            'account_type' => 'member',
            'member_no' => $member->member_no,
            'pin' => '4821',
        ]);

        $response->assertSessionHasErrors('member_no');
        $this->assertGuest('members');
    }

    public function test_the_member_dashboard_requires_member_authentication(): void
    {
        $this->get('/member/dashboard')->assertRedirect('/login');
    }

    public function test_a_signed_in_member_can_view_the_dashboard(): void
    {
        $member = $this->memberWithPin();

        $response = $this->actingAs($member, 'members')->get('/member/dashboard');

        $response->assertOk();
        $response->assertSee($member->member_no);
    }

    public function test_staff_cannot_access_the_member_dashboard(): void
    {
        $this->actingAs($this->user('superadmin'))->get('/member/dashboard')
            ->assertRedirect('/login');
    }

    public function test_a_member_can_sign_out(): void
    {
        $member = $this->memberWithPin();

        $response = $this->actingAs($member, 'members')->post('/member/logout');

        $response->assertRedirect(route('login'));
        $this->assertGuest('members');
    }

    public function test_portal_pages_require_member_authentication(): void
    {
        foreach (['savings', 'shares', 'loans', 'tickets', 'profile'] as $page) {
            $this->get('/member/'.$page)->assertRedirect('/login');
        }
    }

    public function test_a_signed_in_member_can_view_all_portal_pages(): void
    {
        $member = $this->memberWithPin();

        foreach (['dashboard', 'savings', 'shares', 'loans', 'tickets', 'profile'] as $page) {
            $this->actingAs($member, 'members')
                ->get('/member/'.$page)
                ->assertOk();
        }
    }

    public function test_a_member_can_raise_a_support_ticket(): void
    {
        $member = $this->memberWithPin();

        $response = $this->actingAs($member, 'members')->post('/member/tickets', [
            'category' => 'account',
            'subject' => 'Cannot view statement',
            'description' => 'Statement download fails on my phone.',
            'priority' => 'normal',
        ]);

        $response->assertRedirect(route('member.tickets'));

        $ticket = $member->tickets()->latest('id')->firstOrFail();
        $this->assertSame('Cannot view statement', $ticket->subject);
        $this->assertSame('open', $ticket->status);
        $this->assertNotEmpty($ticket->ticket_no);
    }

    public function test_ticket_creation_requires_a_subject(): void
    {
        $member = $this->memberWithPin();

        $this->actingAs($member, 'members')
            ->from('/member/tickets')
            ->post('/member/tickets', ['category' => 'general', 'subject' => ''])
            ->assertSessionHasErrors('subject');
    }

    public function test_the_loans_page_shows_progress_charts_and_repayments(): void
    {
        $member = $this->memberWithPin();

        $this->actingAs($member, 'members')
            ->get('/member/loans')
            ->assertOk()
            ->assertSee('Apply for loan')
            ->assertSee('Est. interest payable')
            ->assertSee('Disbursements vs repayments')
            ->assertSee('Outstanding by status')
            ->assertSee('Repayment history')
            ->assertSee('Upcoming installments');
    }

    public function test_a_member_can_view_the_loan_application_page(): void
    {
        $member = $this->memberWithPin();

        $this->actingAs($member, 'members')
            ->get('/member/loans/apply')
            ->assertOk()
            ->assertSee('Loan application');
    }

    public function test_a_member_can_submit_a_loan_application(): void
    {
        $member = $this->memberWithPin();
        $product = LoanProduct::query()->where('status', 'active')->firstOrFail();

        $response = $this->actingAs($member, 'members')->post('/member/loans', [
            'loan_product_id' => $product->id,
            'principal' => 500000,
            'term_months' => 6,
            'purpose' => 'School fees',
        ]);

        $response->assertRedirect(route('member.loans'));

        $loan = $member->loans()->latest('id')->firstOrFail();
        $this->assertSame($product->id, $loan->loan_product_id);
        $this->assertSame('submitted', $loan->status);
        $this->assertSame('portal', $loan->application_channel);
    }

    public function test_a_member_cannot_apply_for_another_members_loan(): void
    {
        $member = $this->memberWithPin();
        $product = LoanProduct::query()->where('status', 'active')->firstOrFail();

        // member_id is never taken from input — the loan is always for the
        // authenticated member.
        $this->actingAs($member, 'members')->post('/member/loans', [
            'member_id' => 999999,
            'loan_product_id' => $product->id,
            'principal' => 500000,
            'term_months' => 6,
        ])->assertRedirect(route('member.loans'));

        $this->assertSame($member->id, $member->loans()->latest('id')->firstOrFail()->member_id);
    }

    public function test_a_suspended_member_cannot_apply_for_a_loan(): void
    {
        $member = Member::query()->where('status', 'suspended')->firstOrFail();
        $member->forceFill(['mobile_pin' => '1234'])->save();
        $product = LoanProduct::query()->where('status', 'active')->firstOrFail();

        $this->actingAs($member->fresh(), 'members')->post('/member/loans', [
            'loan_product_id' => $product->id,
            'principal' => 500000,
            'term_months' => 6,
        ])->assertForbidden();
    }

    public function test_a_member_can_update_their_contact_details(): void
    {
        $member = $this->memberWithPin();

        $this->actingAs($member, 'members')->put('/member/profile', [
            'phone' => '0712000000',
            'email' => 'member@example.com',
            'district' => 'Ilala',
            'occupation' => 'Teacher',
        ])->assertRedirect(route('member.profile'));

        $member->refresh();
        $this->assertSame('0712000000', $member->phone);
        $this->assertSame('member@example.com', $member->email);
        $this->assertSame('Ilala', $member->district);
    }

    public function test_a_member_can_update_their_personal_details(): void
    {
        $member = $this->memberWithPin();

        $this->actingAs($member, 'members')->put('/member/profile', [
            'first_name' => 'Neema',
            'date_of_birth' => '1990-05-10',
            'gender' => 'female',
            'marital_status' => 'married',
            'nationality' => 'Tanzanian',
        ])->assertRedirect(route('member.profile'));

        $member->refresh();
        $this->assertSame('Neema', $member->first_name);
        $this->assertSame('1990-05-10', $member->date_of_birth?->format('Y-m-d'));
        $this->assertSame('female', $member->gender);
        $this->assertSame('married', $member->marital_status);
        $this->assertSame('Tanzanian', $member->nationality);
    }

    public function test_a_member_cannot_update_verified_identity_or_membership_fields(): void
    {
        $member = $this->memberWithPin();
        $original = [
            'national_id' => $member->national_id,
            'nida_no' => $member->nida_no,
            'passport_no' => $member->passport_no,
            'status' => $member->status,
            'member_no' => $member->member_no,
        ];

        $this->actingAs($member, 'members')->put('/member/profile', [
            'national_id' => 'HACKED-001',
            'nida_no' => 'HACKED-002',
            'passport_no' => 'HACKED-003',
            'status' => 'suspended',
            'member_no' => 'SC-999999',
            'phone' => '0712000000',
        ])->assertRedirect(route('member.profile'));

        $member->refresh();
        $this->assertSame($original['national_id'], $member->national_id);
        $this->assertSame($original['nida_no'], $member->nida_no);
        $this->assertSame($original['passport_no'], $member->passport_no);
        $this->assertSame($original['status'], $member->status);
        $this->assertSame($original['member_no'], $member->member_no);
        $this->assertSame('0712000000', $member->phone);
    }

    public function test_a_member_can_upload_and_remove_their_profile_photo(): void
    {
        Storage::fake('public');
        $member = $this->memberWithPin();

        $this->actingAs($member, 'members')->post('/member/profile/photo', [
            'photo' => UploadedFile::fake()->image('me.jpg'),
        ])->assertRedirect(route('member.profile', ['tab' => 'personal']));

        $member->refresh();
        $this->assertNotNull($member->photo_path);
        Storage::disk('public')->assertExists($member->photo_path);

        $this->actingAs($member, 'members')->delete('/member/profile/photo')
            ->assertRedirect(route('member.profile', ['tab' => 'personal']));

        $this->assertNull($member->fresh()->photo_path);
    }

    public function test_a_member_can_manage_next_of_kin(): void
    {
        $member = $this->memberWithPin();

        $this->actingAs($member, 'members')->post('/member/next-of-kin', [
            'name' => 'Asha Mushi',
            'relationship' => 'sister',
            'phone' => '0712999888',
        ])->assertRedirect();

        $kin = NextOfKin::query()->where('member_id', $member->id)->where('name', 'Asha Mushi')->firstOrFail();
        $this->assertSame('Asha Mushi', $kin->name);

        $this->actingAs($member, 'members')->put('/member/next-of-kin/'.$kin->id, [
            'name' => 'Asha Mushi K.',
            'relationship' => 'sister',
        ])->assertRedirect();

        $this->assertSame('Asha Mushi K.', $kin->fresh()->name);

        $this->actingAs($member, 'members')->delete('/member/next-of-kin/'.$kin->id)->assertRedirect();

        $this->assertNull($kin->fresh());
    }

    public function test_a_member_cannot_touch_another_members_next_of_kin(): void
    {
        $member = $this->memberWithPin();
        $other = Member::query()->where('status', 'active')->where('id', '!=', $member->id)->firstOrFail();
        $kin = NextOfKin::create(['member_id' => $other->id, 'name' => 'Someone Else']);

        $this->actingAs($member, 'members')
            ->put('/member/next-of-kin/'.$kin->id, ['name' => 'Hijacked'])
            ->assertForbidden();

        $this->actingAs($member, 'members')
            ->delete('/member/next-of-kin/'.$kin->id)
            ->assertForbidden();

        $this->assertSame('Someone Else', $kin->fresh()->name);
    }

    public function test_a_member_can_upload_a_document(): void
    {
        Storage::fake('public');
        $member = $this->memberWithPin();

        $this->actingAs($member, 'members')->post('/member/documents', [
            'type' => 'national_id',
            'file' => UploadedFile::fake()->image('id-card.jpg'),
        ])->assertRedirect(route('member.profile', ['tab' => 'documents']));

        $document = $member->documents()->latest('id')->firstOrFail();
        $this->assertSame('national_id', $document->type);
        $this->assertSame('pending', $document->status);
        Storage::disk('public')->assertExists($document->file_path);
    }

    public function test_the_savings_page_shows_accounts_interest_and_charts(): void
    {
        $member = $this->memberWithPin();
        $account = $this->savingsAccount($member, 10, 'simple');

        SavingsTransaction::create([
            'savings_account_id' => $account->id,
            'member_id' => $member->id,
            'reference' => 'ST-'.str()->random(8),
            'type' => 'deposit',
            'amount' => 365000,
            'balance_after' => 365000,
            'status' => 'posted',
            'value_date' => now()->subDays(30)->toDateString(),
        ]);

        $this->actingAs($member, 'members')
            ->get('/member/savings')
            ->assertOk()
            ->assertSee('Est. interest to date')
            ->assertSee('Interest accrued')
            ->assertSee($account->account_no)
            ->assertSee('10.00% p.a.')
            ->assertSee('Money in vs money out');
    }

    public function test_savings_interest_projection_uses_the_product_rate(): void
    {
        $member = $this->activeMember();
        $account = $this->savingsAccount($member, 10, 'simple');

        SavingsTransaction::create([
            'savings_account_id' => $account->id,
            'member_id' => $member->id,
            'reference' => 'ST-'.str()->random(8),
            'type' => 'deposit',
            'amount' => 365000,
            'balance_after' => 365000,
            'status' => 'posted',
            'value_date' => now()->subDays(30)->toDateString(),
        ]);

        // 365,000 at 10% simple for 30 days = 3,000.
        $projection = SavingsService::interestProjection($account->fresh());
        $this->assertEqualsWithDelta(3000, $projection['projected'], 1);
        $this->assertSame(10.0, $projection['rate']);
    }

    public function test_savings_interest_projection_compounds_when_configured(): void
    {
        $member = $this->activeMember();
        $account = $this->savingsAccount($member, 10, 'compound');

        SavingsTransaction::create([
            'savings_account_id' => $account->id,
            'member_id' => $member->id,
            'reference' => 'ST-'.str()->random(8),
            'type' => 'deposit',
            'amount' => 365000,
            'balance_after' => 365000,
            'status' => 'posted',
            'value_date' => now()->subDays(365)->toDateString(),
        ]);

        // Compound daily accrual over a year beats the 36,500 simple result.
        $projection = SavingsService::interestProjection($account->fresh());
        $this->assertGreaterThan(36500, $projection['projected']);
        $this->assertLessThan(40000, $projection['projected']);
    }

    public function test_savings_transactions_can_be_filtered(): void
    {
        $member = $this->memberWithPin();
        $account = $member->savingsAccounts()->firstOrFail();

        $depositRef = 'ST-D'.str()->random(6);
        $withdrawalRef = 'ST-W'.str()->random(6);

        foreach ([['deposit', $depositRef], ['withdrawal', $withdrawalRef]] as [$type, $ref]) {
            SavingsTransaction::create([
                'savings_account_id' => $account->id,
                'member_id' => $member->id,
                'reference' => $ref,
                'type' => $type,
                'amount' => 1000,
                'balance_after' => 1000,
                'status' => 'posted',
                'value_date' => now()->toDateString(),
            ]);
        }

        $this->actingAs($member, 'members')
            ->get('/member/savings?type=withdrawal')
            ->assertOk()
            ->assertSee($withdrawalRef)
            ->assertDontSee($depositRef);
    }

    public function test_a_member_can_open_a_savings_account_with_an_opening_deposit(): void
    {
        $member = $this->memberWithPin();
        $product = $this->savingsProduct(0);

        $this->actingAs($member, 'members')->post('/member/savings/accounts', [
            'savings_product_id' => $product->id,
            'opening_deposit' => 50000,
        ])->assertRedirect(route('member.savings'));

        $account = $member->savingsAccounts()->where('savings_product_id', $product->id)->firstOrFail();
        $this->assertEqualsWithDelta(50000, (float) $account->fresh()->balance, 0.01);
        $this->assertDatabaseHas('savings_transactions', [
            'savings_account_id' => $account->id,
            'type' => 'deposit',
            'channel' => 'portal',
        ]);
    }

    public function test_a_member_cannot_open_a_duplicate_account_for_the_same_product(): void
    {
        $member = $this->memberWithPin();
        $product = $this->savingsProduct(0);

        $payload = ['savings_product_id' => $product->id];

        $this->actingAs($member, 'members')->post('/member/savings/accounts', $payload)
            ->assertRedirect(route('member.savings'));

        $this->actingAs($member, 'members')->from('/member/savings')->post('/member/savings/accounts', $payload)
            ->assertSessionHasErrors('savings_product_id');

        $this->assertSame(1, $member->savingsAccounts()->where('savings_product_id', $product->id)->count());
    }

    public function test_an_opening_deposit_below_the_product_minimum_is_rejected(): void
    {
        $member = $this->memberWithPin();
        $product = $this->savingsProduct(10000);

        $this->actingAs($member, 'members')->from('/member/savings')->post('/member/savings/accounts', [
            'savings_product_id' => $product->id,
            'opening_deposit' => 500,
        ])->assertSessionHasErrors('opening_deposit');

        $this->assertSame(0, $member->savingsAccounts()->where('savings_product_id', $product->id)->count());
    }

    public function test_a_suspended_member_cannot_open_a_savings_account(): void
    {
        $member = Member::query()->where('status', 'suspended')->firstOrFail();
        $product = $this->savingsProduct(0);

        $this->actingAs($member, 'members')->post('/member/savings/accounts', [
            'savings_product_id' => $product->id,
        ])->assertForbidden();
    }

    /**
     * @return SavingsAccount
     */
    protected function savingsAccount(Member $member, float $rate, string $method)
    {
        $product = SavingsProduct::create([
            'name' => 'Test Saver '.str()->random(6),
            'code' => 'TST-'.str()->upper(str()->random(6)),
            'type' => 'ordinary',
            'interest_rate' => $rate,
            'interest_method' => $method,
            'status' => 'active',
        ]);

        return SavingsAccount::create([
            'member_id' => $member->id,
            'savings_product_id' => $product->id,
            'account_no' => 'SV-T'.str()->upper(str()->random(6)),
            'balance' => 0,
            'available_balance' => 0,
            'interest_accrued' => 0,
            'status' => 'active',
            'opened_on' => now()->subDays(60)->toDateString(),
        ]);
    }

    public function test_the_shares_page_shows_accounts_dividends_and_charts(): void
    {
        $member = $this->memberWithPin();

        $this->actingAs($member, 'members')
            ->get('/member/shares')
            ->assertOk()
            ->assertSee('Est. annual dividends')
            ->assertSee('Buy shares')
            ->assertSee('Share capital — last 12 months');
    }

    public function test_a_member_can_purchase_shares(): void
    {
        $member = $this->memberWithPin();
        $product = $this->shareProduct(1000, 10, null, 12);

        $this->actingAs($member, 'members')->post('/member/shares/purchase', [
            'share_product_id' => $product->id,
            'shares' => 25,
        ])->assertRedirect(route('member.shares'));

        $account = $member->shareAccounts()->where('share_product_id', $product->id)->firstOrFail();
        $this->assertSame(25, (int) $account->shares);
        $this->assertEqualsWithDelta(25000, (float) $account->balance, 0.01);
        $this->assertDatabaseHas('share_transactions', [
            'share_account_id' => $account->id,
            'type' => 'purchase',
        ]);
    }

    public function test_a_share_purchase_below_the_minimum_is_rejected(): void
    {
        $member = $this->memberWithPin();
        $product = $this->shareProduct(1000, 10, null, 0);

        $this->actingAs($member, 'members')->from('/member/shares')->post('/member/shares/purchase', [
            'share_product_id' => $product->id,
            'shares' => 5,
        ])->assertSessionHasErrors('shares');

        $this->assertSame(0, $member->shareAccounts()->where('share_product_id', $product->id)->count());
    }

    public function test_a_share_purchase_above_the_maximum_holding_is_rejected(): void
    {
        $member = $this->memberWithPin();
        $product = $this->shareProduct(1000, 0, 20, 0);

        $this->actingAs($member, 'members')->post('/member/shares/purchase', [
            'share_product_id' => $product->id,
            'shares' => 15,
        ])->assertRedirect(route('member.shares'));

        $this->actingAs($member, 'members')->from('/member/shares')->post('/member/shares/purchase', [
            'share_product_id' => $product->id,
            'shares' => 10,
        ])->assertSessionHasErrors('shares');
    }

    public function test_a_suspended_member_cannot_purchase_shares(): void
    {
        $member = Member::query()->where('status', 'suspended')->firstOrFail();
        $product = $this->shareProduct(1000, 0, null, 0);

        $this->actingAs($member, 'members')->post('/member/shares/purchase', [
            'share_product_id' => $product->id,
            'shares' => 10,
        ])->assertForbidden();
    }

    public function test_the_payments_page_lists_payment_options(): void
    {
        $member = $this->memberWithPin();

        $this->actingAs($member, 'members')
            ->get('/member/payments')
            ->assertOk()
            ->assertSee('Loan repayment')
            ->assertSee('Buy shares')
            ->assertSee('Savings top-up')
            ->assertSee('From savings');
    }

    public function test_a_member_can_top_up_and_withdraw_from_a_savings_account(): void
    {
        $member = $this->memberWithPin();
        $account = $this->savingsAccount($member, 5, 'simple');
        SavingsService::deposit($account, 20000, 'portal');

        $this->actingAs($member, 'members')->post('/member/savings/transactions', [
            'savings_account_id' => $account->id,
            'type' => 'deposit',
            'amount' => 5000,
        ])->assertRedirect(route('member.savings'));

        $this->assertEqualsWithDelta(25000, (float) $account->fresh()->balance, 0.01);

        $this->actingAs($member, 'members')->from('/member/savings')->post('/member/savings/transactions', [
            'savings_account_id' => $account->id,
            'type' => 'withdrawal',
            'amount' => 99999,
        ])->assertSessionHasErrors('amount');

        $this->assertEqualsWithDelta(25000, (float) $account->fresh()->balance, 0.01);
    }

    public function test_a_member_can_repay_a_loan_from_the_payments_hub(): void
    {
        $member = $this->memberWithPin();
        $loan = $this->disbursedLoan($member);

        $this->actingAs($member, 'members')->post('/member/payments', [
            'type' => 'loan_repayment',
            'loan_id' => $loan->id,
            'amount' => 10000,
            'funding_source' => 'external',
        ])->assertRedirect(route('member.payments'));

        $this->assertDatabaseHas('loan_repayments', [
            'loan_id' => $loan->id,
            'amount' => 10000,
            'channel' => 'portal',
            'posted_by' => null,
        ]);
        $this->assertEqualsWithDelta(10000, (float) $loan->fresh()->total_paid, 0.01);
    }

    public function test_a_member_can_pay_a_loan_repayment_from_savings(): void
    {
        $member = $this->memberWithPin();
        $loan = $this->disbursedLoan($member);
        $account = $this->savingsAccount($member, 0, 'simple');
        SavingsService::deposit($account, 50000, 'portal');

        $this->actingAs($member, 'members')->post('/member/payments', [
            'type' => 'loan_repayment',
            'loan_id' => $loan->id,
            'amount' => 20000,
            'funding_source' => 'savings',
            'savings_account_id' => $account->id,
        ])->assertRedirect(route('member.payments'));

        $this->assertEqualsWithDelta(30000, (float) $account->fresh()->balance, 0.01);
        $this->assertDatabaseHas('savings_transactions', [
            'savings_account_id' => $account->id,
            'type' => 'withdrawal',
        ]);
        $this->assertEqualsWithDelta(20000, (float) $loan->fresh()->total_paid, 0.01);
    }

    public function test_a_member_can_buy_shares_from_savings_via_the_payments_hub(): void
    {
        $member = $this->memberWithPin();
        $product = $this->shareProduct(1000, 0, null, 0);
        $account = $this->savingsAccount($member, 0, 'simple');
        SavingsService::deposit($account, 50000, 'portal');

        $this->actingAs($member, 'members')->post('/member/payments', [
            'type' => 'share_purchase',
            'share_product_id' => $product->id,
            'shares' => 10,
            'funding_source' => 'savings',
            'savings_account_id' => $account->id,
        ])->assertRedirect(route('member.payments'));

        $shareAccount = $member->shareAccounts()->where('share_product_id', $product->id)->firstOrFail();
        $this->assertSame(10, (int) $shareAccount->shares);
        $this->assertEqualsWithDelta(40000, (float) $account->fresh()->balance, 0.01);
    }

    public function test_a_member_can_top_up_savings_via_the_payments_hub(): void
    {
        $member = $this->memberWithPin();
        $account = $this->savingsAccount($member, 0, 'simple');

        $this->actingAs($member, 'members')->post('/member/payments', [
            'type' => 'savings_topup',
            'savings_account_id' => $account->id,
            'amount' => 15000,
        ])->assertRedirect(route('member.payments'));

        $this->assertEqualsWithDelta(15000, (float) $account->fresh()->balance, 0.01);
    }

    public function test_a_suspended_member_cannot_make_payments(): void
    {
        $member = Member::query()->where('status', 'suspended')->firstOrFail();

        $this->actingAs($member, 'members')->post('/member/payments', [
            'type' => 'savings_topup',
            'savings_account_id' => 1,
            'amount' => 100,
        ])->assertForbidden();
    }

    /**
     * Create a disbursed loan with one pending installment for the member.
     */
    protected function disbursedLoan(Member $member): Loan
    {
        $loan = Loan::create([
            'loan_no' => 'LN-T'.str()->upper(str()->random(6)),
            'member_id' => $member->id,
            'branch_id' => $member->branch_id,
            'loan_product_id' => LoanProduct::query()->firstOrFail()->id,
            'principal' => 100000,
            'interest_rate' => 10,
            'interest_method' => 'declining_balance',
            'term_months' => 12,
            'repayment_frequency' => 'monthly',
            'purpose' => 'Test loan',
            'applied_on' => now()->subMonth()->toDateString(),
            'disbursed_on' => now()->subMonth()->toDateString(),
            'status' => 'disbursed',
            'approved_amount' => 100000,
            'outstanding_balance' => 100000,
            'total_repayable' => 110000,
            'total_interest' => 10000,
            'total_paid' => 0,
            'processing_fee' => 0,
            'insurance_fee' => 0,
            'par_bucket' => 'current',
        ]);

        $loan->schedules()->create([
            'installment_no' => 1,
            'due_date' => now()->addMonth()->toDateString(),
            'principal_due' => 8000,
            'interest_due' => 800,
            'fee_due' => 0,
            'penalty_due' => 0,
            'total_due' => 8800,
            'status' => 'pending',
        ]);

        return $loan;
    }

    protected function shareProduct(float $value, int $minShares, ?int $maxShares, float $dividendRate): ShareProduct
    {
        return ShareProduct::create([
            'name' => 'Portal Shares '.str()->random(6),
            'code' => 'PSH-'.str()->upper(str()->random(6)),
            'share_value' => $value,
            'min_shares' => $minShares,
            'max_shares' => $maxShares,
            'dividend_rate' => $dividendRate,
            'status' => 'active',
        ]);
    }

    protected function savingsProduct(float $minDeposit): SavingsProduct
    {
        return SavingsProduct::create([
            'name' => 'Portal Saver '.str()->random(6),
            'code' => 'PRS-'.str()->upper(str()->random(6)),
            'type' => 'ordinary',
            'interest_rate' => 5,
            'interest_method' => 'simple',
            'min_deposit' => $minDeposit,
            'status' => 'active',
        ]);
    }
}
