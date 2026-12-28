<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Member;
use Tests\Concerns\RefreshesDatabaseOnce;
use Tests\TestCase;

class MemberRegistrationTest extends TestCase
{
    use RefreshesDatabaseOnce;

    protected function memberWithStatus(string $status): Member
    {
        return Member::create([
            'member_no' => 'T-'.strtoupper(uniqid()),
            'first_name' => 'Test',
            'last_name' => 'Member',
            'phone' => '+255 700 000 000',
            'status' => $status,
            'member_category' => 'ordinary',
        ]);
    }

    protected function validPayload(array $overrides = []): array
    {
        return array_merge([
            'first_name' => 'Rehema',
            'last_name' => 'Sanga',
            'gender' => 'female',
            'date_of_birth' => '1990-05-14',
            'nationality' => 'Tanzanian',
            'id_type' => 'nida',
            'nida_no' => '19-000000-00001-00000-00000-00',
            'phone' => '+255 712 345 678',
            'email' => 'rehema@example.com',
            'region' => 'Dar es Salaam',
            'district' => 'Ilala',
            'address' => 'Plot 12, Msimbazi street',
            'nok_name' => 'Juma Sanga',
            'nok_relationship' => 'Spouse',
            'nok_phone' => '+255 713 000 111',
            'nominee_name' => 'Neema Sanga',
            'nominee_relationship' => 'Daughter',
            'occupation' => 'Teacher',
            'member_category' => 'ordinary',
        ], $overrides);
    }

    public function test_the_online_application_page_is_visible_to_guests(): void
    {
        $this->get('/apply')->assertOk()->assertSee('Become a member');
    }

    public function test_a_guest_can_submit_an_online_application(): void
    {
        $response = $this->post('/apply', $this->validPayload());

        $response->assertRedirect(route('application.create'));
        $response->assertSessionHas('status');

        $member = Member::query()->where('nida_no', '19-000000-00001-00000-00000-00')->firstOrFail();

        $this->assertSame('submitted', $member->status);
        $this->assertSame('online', $member->application_channel);
        $this->assertNotEmpty($member->member_no);
        $this->assertNotNull($member->applied_on);
        $this->assertSame('Rehema Sanga', $member->full_name);
        $this->assertSame('Juma Sanga', $member->nextOfKin()->value('name'));
        $this->assertSame('Neema Sanga', $member->nominee_name);
    }

    public function test_online_application_rejects_a_duplicate_identity_number(): void
    {
        $existing = Member::query()->whereNotNull('nida_no')->firstOrFail();

        $response = $this->from('/apply')->post('/apply', $this->validPayload([
            'nida_no' => $existing->nida_no,
        ]));

        $response->assertSessionHasErrors('form');
        $this->assertFalse(Member::query()->where('email', 'rehema@example.com')->exists());
    }

    public function test_online_application_requires_a_valid_email_and_phone(): void
    {
        $response = $this->from('/apply')->post('/apply', $this->validPayload([
            'phone' => '',
            'email' => 'not-an-email',
        ]));

        $response->assertSessionHasErrors(['phone', 'email']);
        $this->assertSame(0, Member::query()->where('nida_no', '19-000000-00001-00000-00000-00')->count());
    }

    public function test_the_staff_wizard_requires_authentication(): void
    {
        $this->get(route('members.register'))->assertRedirect('/login');
    }

    public function test_the_staff_wizard_is_forbidden_without_member_create_permission(): void
    {
        $this->actingAs($this->user('procurement'))
            ->get(route('members.register'))
            ->assertStatus(403);
    }

    public function test_staff_can_register_a_member_through_the_wizard(): void
    {
        $admin = $this->user('superadmin');
        $branch = Branch::query()->firstOrFail();

        $response = $this->actingAs($admin)->post(route('members.register.store'), $this->validPayload([
            'branch_id' => $branch->id,
            'application_channel' => 'walk_in',
            'nida_no' => '19-000000-00002-00000-00000-00',
        ]));

        $response->assertRedirect(route('modules.index', 'members'));
        $response->assertSessionHas('status');

        $member = Member::query()->where('nida_no', '19-000000-00002-00000-00000-00')->firstOrFail();

        $this->assertSame('pending', $member->status);
        $this->assertSame('walk_in', $member->application_channel);
        $this->assertEquals($branch->id, $member->branch_id);
    }

    public function test_staff_registration_requires_a_branch(): void
    {
        $admin = $this->user('superadmin');

        $response = $this->actingAs($admin)->from(route('members.register'))->post(route('members.register.store'), $this->validPayload([
            'branch_id' => '',
            'nida_no' => '19-000000-00003-00000-00000-00',
        ]));

        $response->assertSessionHasErrors('branch_id');
        $this->assertSame(0, Member::query()->where('nida_no', '19-000000-00003-00000-00000-00')->count());
    }

    public function test_pending_member_can_be_verified_and_activated(): void
    {
        $admin = $this->user('superadmin');
        $member = $this->memberWithStatus('pending');

        $this->actingAs($admin)
            ->post(route('modules.action', ['members', $member->id, 'verify']), ['notes' => 'Docs checked'])
            ->assertRedirect(route('modules.index', 'members'));

        $member->refresh();
        $this->assertSame('verified', $member->status);
        $this->assertEquals($admin->id, $member->verified_by);
        $this->assertNotNull($member->verified_at);

        $this->actingAs($admin)
            ->post(route('modules.action', ['members', $member->id, 'activate']), ['membership_fee' => 5000])
            ->assertRedirect(route('modules.index', 'members'));

        $member->refresh();
        $this->assertSame('active', $member->status);
        $this->assertEquals(5000, (float) $member->membership_fee);
    }

    public function test_active_member_can_be_suspended_reinstated_and_exited(): void
    {
        $admin = $this->user('superadmin');
        $member = $this->memberWithStatus('active');

        $this->actingAs($admin)
            ->post(route('modules.action', ['members', $member->id, 'suspend']), ['reason' => 'Loan arrears'])
            ->assertRedirect(route('modules.index', 'members'));
        $this->assertSame('suspended', $member->fresh()->status);

        $this->actingAs($admin)
            ->post(route('modules.action', ['members', $member->id, 'reinstate']))
            ->assertRedirect(route('modules.index', 'members'));
        $this->assertSame('active', $member->fresh()->status);

        $this->actingAs($admin)
            ->post(route('modules.action', ['members', $member->id, 'exit']), [
                'exit_type' => 'resignation',
                'reason' => 'Relocating',
            ])
            ->assertRedirect(route('modules.index', 'members'));

        $member->refresh();
        $this->assertSame('exited', $member->status);
        $this->assertStringContainsString('EXIT RESIGNATION', $member->notes);
    }

    public function test_suspend_requires_a_reason(): void
    {
        $admin = $this->user('superadmin');
        $member = $this->memberWithStatus('active');

        $this->actingAs($admin)
            ->from(route('modules.index', 'members'))
            ->post(route('modules.action', ['members', $member->id, 'suspend']), ['reason' => ''])
            ->assertSessionHasErrors('reason');

        $this->assertSame('active', $member->fresh()->status);
    }

    public function test_active_member_can_be_transferred_between_branches(): void
    {
        $admin = $this->user('superadmin');
        $member = $this->memberWithStatus('active');
        $branches = Branch::query()->limit(2)->pluck('id');
        $this->assertGreaterThanOrEqual(2, $branches->count());

        $this->actingAs($admin)
            ->post(route('modules.action', ['members', $member->id, 'transfer']), [
                'branch_id' => (string) $branches[1],
                'reason' => 'Moved residence',
            ])
            ->assertRedirect(route('modules.index', 'members'));

        $member->refresh();
        $this->assertEquals($branches[1], $member->branch_id);
        $this->assertStringContainsString('TRANSFER', (string) $member->notes);
    }

    public function test_a_user_without_lifecycle_permission_cannot_run_member_actions(): void
    {
        $user = $this->user('cashier');
        $member = $this->memberWithStatus('pending');

        $this->actingAs($user)
            ->post(route('modules.action', ['members', $member->id, 'verify']))
            ->assertStatus(403);

        $this->assertSame('pending', $member->fresh()->status);
    }
}
