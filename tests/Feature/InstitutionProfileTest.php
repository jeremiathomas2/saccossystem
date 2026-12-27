<?php

namespace Tests\Feature;

use App\Models\Organization;
use Tests\Concerns\RefreshesDatabaseOnce;
use Tests\TestCase;

class InstitutionProfileTest extends TestCase
{
    use RefreshesDatabaseOnce;

    public function test_profile_updates_propagate_to_the_login_page_and_shell(): void
    {
        $admin = $this->user('superadmin');

        $this->actingAs($admin)->put(route('settings.update'), [
            'name' => 'Test Cooperative Society',
            'short_name' => 'TEST SACCOS',
            'registration_no' => 'REG-12345',
            'tin' => '999-000-111',
            'email' => 'hello@testcoop.co.tz',
            'phone' => '+255 700 999 888',
            'address' => '1 Test Avenue',
            'region' => 'Test Region',
            'district' => 'Test District',
        ])->assertRedirect();

        $organization = Organization::query()->firstOrFail();
        $this->assertSame('Test Cooperative Society', $organization->name);
        $this->assertSame('TEST SACCOS', $organization->short_name);

        // End the authenticated session so the guest login page can be checked.
        $this->post(route('logout'));

        // Guest login page renders the saved institution details.
        $this->get(route('login'))
            ->assertOk()
            ->assertSee('Test Cooperative Society')
            ->assertSee('REG-12345')
            ->assertSee('1 Test Avenue, Test District, Test Region')
            ->assertSee('hello@testcoop.co.tz');

        // Auth layout title uses the short name.
        $this->get(route('login'))->assertSee('TEST SACCOS', false);

        // The authenticated shell (sidebar brand + page title) picks it up too.
        $this->actingAs($admin)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertSee('TEST SACCOS', false);

        // Print reports carry the updated letterhead.
        $this->actingAs($admin)
            ->get(route('reports.print', ['report' => 'trial-balance']))
            ->assertOk()
            ->assertSee('Test Cooperative Society')
            ->assertSee('REG-12345');
    }

    public function test_profile_update_requires_permission(): void
    {
        $cashier = $this->user('cashier');

        $this->actingAs($cashier)
            ->put(route('settings.update'), ['name' => 'Hijacked Name'])
            ->assertStatus(403);
    }
}
