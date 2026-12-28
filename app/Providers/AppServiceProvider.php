<?php

namespace App\Providers;

use Illuminate\Foundation\DevCommands;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // Bind the dev server to all interfaces so the mobile app can reach
        // the API (/api/v1) from another device on the same network.
        // Override with SACCOS_DEV_HOST if a different bind address is needed.
        DevCommands::artisan('serve --host='.env('SACCOS_DEV_HOST', '0.0.0.0'), 'server');
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        //
    }
}
