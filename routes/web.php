<?php

use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\Auth\PasswordController;
use App\Http\Controllers\AnalyticsController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\ModuleController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\SearchController;
use App\Http\Controllers\SettingsController;
use Illuminate\Support\Facades\Route;

Route::redirect('/', '/dashboard');

Route::middleware('guest')->group(function () {
    Route::get('/login', [LoginController::class, 'show'])->name('login');
    Route::post('/login', [LoginController::class, 'store'])->name('login.attempt');

    Route::get('/forgot-password', [PasswordController::class, 'showRequest'])->name('password.request');
    Route::post('/forgot-password', [PasswordController::class, 'sendLink'])->name('password.email');
    Route::get('/reset-password/{token}', [PasswordController::class, 'showReset'])->name('password.reset');
    Route::post('/reset-password', [PasswordController::class, 'reset'])->name('password.store');
});

Route::middleware('auth')->group(function () {
    Route::post('/logout', [LoginController::class, 'destroy'])->name('logout');

    Route::get('/dashboard', DashboardController::class)->name('dashboard');

    Route::get('/dashboard/analytics/data', [AnalyticsController::class, 'data'])->name('analytics.data');
    Route::get('/dashboard/analytics/drill', [AnalyticsController::class, 'drill'])->name('analytics.drill');
    Route::get('/dashboard/analytics/export', [AnalyticsController::class, 'export'])->name('analytics.export');
    Route::get('/dashboard/analytics/print', [AnalyticsController::class, 'print'])->name('analytics.print');

    Route::get('/search', SearchController::class)->name('search');

    Route::get('/m/{module}/export', [ModuleController::class, 'export'])->name('modules.export');
    Route::get('/m/{module}', [ModuleController::class, 'index'])->name('modules.index');
    Route::post('/m/{module}', [ModuleController::class, 'store'])->name('modules.store');
    Route::get('/m/{module}/{id}/panel', [ModuleController::class, 'panel'])->name('modules.panel');
    Route::get('/m/{module}/{id}', [ModuleController::class, 'show'])->name('modules.show');

    Route::get('/profile', [ProfileController::class, 'show'])->name('profile.show');
    Route::put('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::put('/profile/password', [ProfileController::class, 'updatePassword'])->name('profile.password');

    Route::get('/reports', [ReportController::class, 'index'])->name('reports.index');
    Route::get('/reports/export', [ReportController::class, 'export'])->name('reports.export');
    Route::get('/reports/print', [ReportController::class, 'print'])->name('reports.print');

    Route::get('/settings', [SettingsController::class, 'index'])->name('settings.index');
    Route::put('/settings', [SettingsController::class, 'update'])->name('settings.update');
    Route::get('/settings/intelligence', [SettingsController::class, 'intelligence'])->name('settings.intelligence');
});
