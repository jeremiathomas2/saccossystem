<?php

namespace Tests\Feature;

use Tests\TestCase;

class ExampleTest extends TestCase
{
    /**
     * The root URL forwards guests into the authenticated application.
     */
    public function test_the_root_url_redirects_to_the_dashboard(): void
    {
        $this->get('/')->assertRedirect('/dashboard');
    }

    /**
     * The login screen is reachable for guests.
     */
    public function test_the_login_screen_is_reachable(): void
    {
        $this->get('/login')->assertStatus(200);
    }
}
