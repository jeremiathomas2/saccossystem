<?php

use App\Http\Controllers\AnalyticsController;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\Auth\PasswordController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\ModuleController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\SearchController;
use App\Http\Controllers\SettingsController;
use App\Http\Controllers\UserManagementController;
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

    // Staff administration lives under /m/users but is handled by a dedicated
    // controller; these must be registered before the generic module routes.
    Route::get('/m/users/create', [UserManagementController::class, 'create'])->name('users.create');
    Route::post('/m/users', [UserManagementController::class, 'store'])->name('users.store');
    Route::get('/m/users/{user}/edit', [UserManagementController::class, 'edit'])->name('users.edit');
    Route::put('/m/users/{user}', [UserManagementController::class, 'update'])->name('users.update');
    Route::post('/m/users/{user}/suspend', [UserManagementController::class, 'suspend'])->name('users.suspend');
    Route::post('/m/users/{user}/reactivate', [UserManagementController::class, 'reactivate'])->name('users.reactivate');
    Route::post('/m/users/{user}/unlock', [UserManagementController::class, 'unlock'])->name('users.unlock');
    Route::post('/m/users/{user}/disable-mfa', [UserManagementController::class, 'disableMfa'])->name('users.mfa.disable');
    Route::post('/m/users/{user}/reset-password', [UserManagementController::class, 'resetPassword'])->name('users.password.reset');
    Route::delete('/m/users/{user}', [UserManagementController::class, 'destroy'])->name('users.destroy');

    Route::get('/m/{module}/export', [ModuleController::class, 'export'])->name('modules.export');
    Route::get('/m/{module}', [ModuleController::class, 'index'])->name('modules.index');
    Route::post('/m/{module}', [ModuleController::class, 'store'])->name('modules.store');
    Route::get('/m/{module}/{id}/panel', [ModuleController::class, 'panel'])->name('modules.panel');
    Route::post('/m/{module}/{id}/action/{action}', [ModuleController::class, 'action'])->name('modules.action');
    Route::get('/m/{module}/{id}/edit', [ModuleController::class, 'edit'])->name('modules.edit');
    Route::put('/m/{module}/{id}', [ModuleController::class, 'update'])->name('modules.update');
    Route::delete('/m/{module}/{id}', [ModuleController::class, 'destroy'])->name('modules.destroy');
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
