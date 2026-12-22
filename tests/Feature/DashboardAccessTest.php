<?php

namespace Tests\Feature;

use Tests\Concerns\RefreshesDatabaseOnce;
use Tests\TestCase;

class DashboardAccessTest extends TestCase
{
    use RefreshesDatabaseOnce;

    public function test_the_dashboard_requires_authentication(): void
    {
        $this->get('/dashboard')->assertRedirect('/login');
    }

    /**
     * Every seeded role opens a dashboard built for that role.
     */
    public function test_every_role_reaches_its_dashboard(): void
    {
        foreach (config('saccos.role_usernames') as $role => $username) {
            $user = $this->user($username);

            $response = $this->actingAs($user)->get('/dashboard');

            $response->assertStatus(200, "Dashboard failed for role [{$role}] as [{$username}].");
            $response->assertSee($user->dashboardLabel());
        }
    }

    public function test_the_super_admin_uses_the_administration_dashboard(): void
    {
        $user = $this->user('superadmin');

        $this->assertSame('admin', $user->dashboard());

        $this->actingAs($user)
            ->get('/dashboard')
            ->assertStatus(200)
            ->assertSee('Administration dashboard');
    }

    public function test_the_dashboard_route_is_named(): void
    {
        $this->assertSame(url('/dashboard'), route('dashboard'));
    }
}
