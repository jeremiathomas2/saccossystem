<?php

namespace Tests\Feature;

use App\Models\Member;
use App\Support\Modules;
use Tests\Concerns\RefreshesDatabaseOnce;
use Tests\TestCase;

class ModuleAccessTest extends TestCase
{
    use RefreshesDatabaseOnce;

    public function test_every_registered_module_renders_for_a_super_admin(): void
    {
        $admin = $this->user('superadmin');

        $this->assertNotEmpty(Modules::keys());

        foreach (Modules::keys() as $key) {
            $this->actingAs($admin)
                ->get(route('modules.index', $key))
                ->assertStatus(200, "Module [{$key}] failed to render.");
        }
    }

    public function test_an_unknown_module_returns_a_not_found_response(): void
    {
        $this->actingAs($this->user('superadmin'))
            ->get(route('modules.index', 'does-not-exist'))
            ->assertStatus(404);
    }

    public function test_module_access_requires_authentication(): void
    {
        $this->get(route('modules.index', 'members'))->assertRedirect('/login');
    }

    public function test_a_module_without_the_required_permission_is_forbidden(): void
    {
        // The procurement officer has no member.view grant.
        $user = $this->user('procurement');

        $this->assertFalse($user->hasPermission('member.view'));

        $this->actingAs($user)
            ->get(route('modules.index', 'members'))
            ->assertStatus(403);
    }

    public function test_a_member_can_be_registered_through_the_module_form(): void
    {
        $admin = $this->user('superadmin');
        $branchId = (string) \App\Models\Branch::query()->value('id');

        $response = $this->actingAs($admin)->post(route('modules.store', 'members'), [
            'first_name' => 'Asha',
            'last_name' => 'Mwinyi',
            'phone' => '+255 700 111 222',
            'branch_id' => $branchId,
            'member_category' => 'ordinary',
            'status' => 'pending',
        ]);

        $response->assertRedirect(route('modules.index', 'members'));

        $member = Member::query()->where('first_name', 'Asha')->where('last_name', 'Mwinyi')->first();

        $this->assertNotNull($member);
        $this->assertNotEmpty($member->member_no);
    }

    public function test_a_module_without_a_form_rejects_stores(): void
    {
        $admin = $this->user('superadmin');

        // 'audit-log' is a read-only module and declares no store form.
        $this->actingAs($admin)
            ->post(route('modules.store', 'audit-log'), [])
            ->assertStatus(404);
    }
}
