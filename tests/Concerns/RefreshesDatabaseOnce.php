<?php

namespace Tests\Concerns;

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\RefreshDatabaseState;

/**
 * Migrate and seed the demonstration dataset once per test run.
 *
 * The seed is committed into the in-memory database snapshot that
 * RefreshDatabase restores before every test, so each test starts from a
 * complete, isolated dataset without paying the seeding cost repeatedly.
 */
trait RefreshesDatabaseOnce
{
    use RefreshDatabase {
        refreshTestDatabase as protected parentRefreshTestDatabase;
    }

    protected function refreshTestDatabase()
    {
        if (! RefreshDatabaseState::$migrated) {
            $this->artisan('migrate:fresh', $this->migrateFreshUsing());

            $this->app[Kernel::class]->setArtisan(null);

            $this->seed();

            $this->updateLocalCacheOfInMemoryDatabases();

            RefreshDatabaseState::$migrated = true;
        }

        $this->beginDatabaseTransaction();
    }
}
