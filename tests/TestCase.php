<?php

namespace Tests;

use App\Models\User;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // Views reference @vite assets that are not compiled during tests.
        $this->withoutVite();
    }

    /**
     * Resolve a seeded staff account by username.
     */
    protected function user(string $username): User
    {
        return User::query()->where('username', $username)->firstOrFail();
    }

    /**
     * Resolve the development password shared by every seeded account.
     */
    protected function demoPassword(): string
    {
        return (string) config('saccos.demo_password');
    }
}
