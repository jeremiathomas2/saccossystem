<?php

use App\Http\Controllers\AnalyticsController;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\Auth\MemberActivationController;
use App\Http\Controllers\Auth\PasswordController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\Member\AnalyticsController as MemberAnalyticsController;
use App\Http\Controllers\Member\AuthController as MemberAuthController;
use App\Http\Controllers\Member\DashboardController as MemberDashboardController;
use App\Http\Controllers\Member\PortalController as MemberPortalController;
use App\Http\Controllers\Member\RegistrationController as MemberRegistrationController;
use App\Http\Controllers\MemberApplicationController;
use App\Http\Controllers\MemberPhotoController;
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

    Route::get('/activate', [MemberActivationController::class, 'show'])->name('account.activate');
    Route::post('/activate', [MemberActivationController::class, 'store'])->name('account.activate.store');

    Route::get('/apply', [MemberApplicationController::class, 'create'])->name('application.create');
    Route::post('/apply', [MemberApplicationController::class, 'store'])->name('application.store');
});

Route::middleware('auth:members')->prefix('member')->name('member.')->group(function () {
    Route::get('/dashboard', MemberDashboardController::class)->name('dashboard');
    Route::get('/analytics/data', [MemberAnalyticsController::class, 'data'])->name('analytics.data');
    Route::get('/analytics/drill', [MemberAnalyticsController::class, 'drill'])->name('analytics.drill');
    Route::get('/analytics/export', [MemberAnalyticsController::class, 'export'])->name('analytics.export');
    Route::get('/analytics/print', [MemberAnalyticsController::class, 'print'])->name('analytics.print');
    Route::get('/savings', [MemberPortalController::class, 'savings'])->name('savings');
    Route::post('/savings/accounts', [MemberPortalController::class, 'storeSavingsAccount'])->name('savings.accounts.store');
    Route::post('/savings/transactions', [MemberPortalController::class, 'storeSavingsTransaction'])->name('savings.transactions.store');
    Route::get('/payments', [MemberPortalController::class, 'payments'])->name('payments');
    Route::post('/payments', [MemberPortalController::class, 'storePayment'])->name('payments.store');
    Route::get('/shares', [MemberPortalController::class, 'shares'])->name('shares');
    Route::post('/shares/purchase', [MemberPortalController::class, 'storeSharePurchase'])->name('shares.purchase');
    Route::get('/loans', [MemberPortalController::class, 'loans'])->name('loans');
    Route::get('/loans/apply', [MemberPortalController::class, 'loanApply'])->name('loans.apply');
    Route::post('/loans', [MemberPortalController::class, 'storeLoan'])->name('loans.store');
    Route::get('/tickets', [MemberPortalController::class, 'tickets'])->name('tickets');
    Route::post('/tickets', [MemberPortalController::class, 'storeTicket'])->name('tickets.store');
    Route::get('/profile', [MemberPortalController::class, 'profile'])->name('profile');
    Route::put('/profile', [MemberPortalController::class, 'updateProfile'])->name('profile.update');
    Route::post('/profile/photo', [MemberPortalController::class, 'updatePhoto'])->name('profile.photo');
    Route::delete('/profile/photo', [MemberPortalController::class, 'removePhoto'])->name('profile.photo.destroy');
    Route::post('/next-of-kin', [MemberPortalController::class, 'storeNextOfKin'])->name('nok.store');
    Route::put('/next-of-kin/{kin}', [MemberPortalController::class, 'updateNextOfKin'])->name('nok.update');
    Route::delete('/next-of-kin/{kin}', [MemberPortalController::class, 'destroyNextOfKin'])->name('nok.destroy');
    Route::post('/documents', [MemberPortalController::class, 'storeDocument'])->name('documents.store');
    Route::post('/logout', [MemberAuthController::class, 'logout'])->name('logout');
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
    Route::post('/m/users/{user}/photo', [UserManagementController::class, 'updatePhoto'])->name('users.photo');
    Route::delete('/m/users/{user}/photo', [UserManagementController::class, 'destroyPhoto'])->name('users.photo.destroy');
    Route::delete('/m/users/{user}', [UserManagementController::class, 'destroy'])->name('users.destroy');
    Route::post('/m/members/{member}/photo', [MemberPhotoController::class, 'update'])->name('members.photo');
    Route::delete('/m/members/{member}/photo', [MemberPhotoController::class, 'destroy'])->name('members.photo.destroy');
    Route::get('/m/members/register', [MemberRegistrationController::class, 'create'])->name('members.register');
    Route::post('/m/members/register', [MemberRegistrationController::class, 'store'])->name('members.register.store');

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
    Route::post('/profile/photo', [ProfileController::class, 'updatePhoto'])->name('profile.photo');
    Route::delete('/profile/photo', [ProfileController::class, 'destroyPhoto'])->name('profile.photo.destroy');
    Route::put('/profile/password', [ProfileController::class, 'updatePassword'])->name('profile.password');

    Route::get('/reports', [ReportController::class, 'index'])->name('reports.index');
    Route::get('/reports/export', [ReportController::class, 'export'])->name('reports.export');
    Route::get('/reports/print', [ReportController::class, 'print'])->name('reports.print');

    Route::get('/settings', [SettingsController::class, 'index'])->name('settings.index');
    Route::put('/settings', [SettingsController::class, 'update'])->name('settings.update');
    Route::get('/settings/intelligence', [SettingsController::class, 'intelligence'])->name('settings.intelligence');
});
