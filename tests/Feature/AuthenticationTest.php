<?php

namespace Tests\Feature;

use Tests\Concerns\RefreshesDatabaseOnce;
use Tests\TestCase;

class AuthenticationTest extends TestCase
{
    use RefreshesDatabaseOnce;

    public function test_guests_are_redirected_to_the_login_screen(): void
    {
        $this->get('/dashboard')->assertRedirect('/login');
    }

    public function test_a_user_can_sign_in_with_valid_credentials(): void
    {
        $response = $this->post('/login', [
            'username' => 'superadmin',
            'password' => $this->demoPassword(),
        ]);

        $response->assertRedirect(route('dashboard'));
        $this->assertAuthenticatedAs($this->user('superadmin'));
    }

    public function test_a_successful_login_is_recorded_in_the_history(): void
    {
        $this->post('/login', [
            'username' => 'accountant',
            'password' => $this->demoPassword(),
        ]);

        $this->assertDatabaseHas('login_histories', [
            'username' => 'accountant',
            'status' => 'success',
        ]);
    }

    public function test_invalid_credentials_are_rejected(): void
    {
        $response = $this->from('/login')->post('/login', [
            'username' => 'superadmin',
            'password' => 'wrong-password',
        ]);

        $response->assertRedirect('/login');
        $response->assertSessionHasErrors('username');
        $this->assertGuest();
    }

    public function test_a_failed_login_increments_the_attempt_counter(): void
    {
        $this->from('/login')->post('/login', [
            'username' => 'superadmin',
            'password' => 'wrong-password',
        ]);

        $this->assertSame(1, $this->user('superadmin')->failed_login_attempts);
        $this->assertDatabaseHas('login_histories', [
            'username' => 'superadmin',
            'status' => 'failed',
        ]);
    }

    public function test_the_account_locks_after_the_maximum_failed_attempts(): void
    {
        $max = (int) config('saccos.security.max_failed_attempts');

        for ($i = 0; $i < $max; $i++) {
            $this->from('/login')->post('/login', [
                'username' => 'superadmin',
                'password' => 'wrong-password',
            ]);
        }

        $user = $this->user('superadmin');

        $this->assertSame($max, $user->failed_login_attempts);
        $this->assertTrue($user->isLocked());
    }

    public function test_a_locked_account_cannot_sign_in_even_with_the_correct_password(): void
    {
        $user = $this->user('superadmin');
        $user->forceFill(['locked_until' => now()->addMinutes(15)])->save();

        $response = $this->from('/login')->post('/login', [
            'username' => 'superadmin',
            'password' => $this->demoPassword(),
        ]);

        $response->assertSessionHasErrors('username');
        $this->assertGuest();
    }

    public function test_an_inactive_account_cannot_sign_in(): void
    {
        $this->user('superadmin')->forceFill(['is_active' => false])->save();

        $response = $this->from('/login')->post('/login', [
            'username' => 'superadmin',
            'password' => $this->demoPassword(),
        ]);

        $response->assertSessionHasErrors('username');
        $this->assertGuest();
    }

    public function test_a_user_can_sign_out(): void
    {
        $this->actingAs($this->user('superadmin'));

        $response = $this->post('/logout');

        $response->assertRedirect(route('login'));
        $this->assertGuest();
    }

    public function test_the_demo_accounts_are_listed_on_the_login_screen_in_testing(): void
    {
        $response = $this->get('/login');

        $response->assertStatus(200);
        $response->assertSee('superadmin');
    }
}
