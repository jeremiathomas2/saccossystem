<?php

use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\Member\AccountController;
use App\Http\Controllers\Api\Member\DashboardController;
use App\Http\Controllers\Api\Member\LoanController;
use App\Http\Controllers\Api\Member\NotificationController;
use App\Http\Controllers\Api\Member\ProfileController;
use App\Http\Controllers\Api\Staff\CashierController;
use App\Http\Controllers\Api\Staff\DashboardController as StaffDashboardController;
use App\Http\Controllers\Api\Staff\LoanController as StaffLoanController;
use App\Http\Controllers\Api\Staff\ProfileController as StaffProfileController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->group(function () {
    Route::get('/config', [AuthController::class, 'config'])->name('api.config');

    Route::prefix('auth')->group(function () {
        Route::post('/staff/login', [AuthController::class, 'staffLogin'])->name('api.auth.staff.login');
        Route::post('/member/login', [AuthController::class, 'memberLogin'])->name('api.auth.member.login');
        Route::post('/member/activate', [AuthController::class, 'memberActivate'])->name('api.auth.member.activate');

        Route::middleware('api.auth')->group(function () {
            Route::post('/logout', [AuthController::class, 'logout'])->name('api.auth.logout');
            Route::get('/me', [AuthController::class, 'me'])->name('api.auth.me');
        });
    });

    Route::middleware('api.auth')->prefix('member')->group(function () {
        Route::get('/dashboard', [DashboardController::class, 'index'])->name('api.member.dashboard');
        Route::get('/accounts', [AccountController::class, 'index'])->name('api.member.accounts');
        Route::get('/transactions', [AccountController::class, 'transactions'])->name('api.member.transactions');
        Route::post('/deposits', [AccountController::class, 'storeDeposit'])->name('api.member.deposits.store');
        Route::get('/loan-products', [LoanController::class, 'products'])->name('api.member.loan-products');
        Route::get('/loans', [LoanController::class, 'index'])->name('api.member.loans.index');
        Route::post('/loans', [LoanController::class, 'store'])->name('api.member.loans.store');
        Route::get('/loans/{id}', [LoanController::class, 'show'])->name('api.member.loans.show');
        Route::post('/loans/{id}/repayments', [LoanController::class, 'storeRepayment'])->name('api.member.loans.repay');
        Route::get('/notifications', [NotificationController::class, 'index'])->name('api.member.notifications');
        Route::get('/profile', [ProfileController::class, 'show'])->name('api.member.profile');
        Route::put('/profile/pin', [ProfileController::class, 'updatePin'])->name('api.member.profile.pin');
        Route::post('/profile/photo', [ProfileController::class, 'updatePhoto'])->name('api.member.profile.photo');
    });

    Route::middleware('api.auth')->prefix('staff')->group(function () {
        Route::get('/profile', [StaffProfileController::class, 'show'])->name('api.staff.profile');
        Route::post('/profile/photo', [StaffProfileController::class, 'updatePhoto'])->name('api.staff.profile.photo');
        Route::get('/dashboard', [StaffDashboardController::class, 'index'])->name('api.staff.dashboard');
        Route::get('/loan-applications', [StaffLoanController::class, 'index'])->name('api.staff.loans.index');
        Route::get('/loan-applications/{id}', [StaffLoanController::class, 'show'])->name('api.staff.loans.show');
        Route::post('/loan-applications/{id}/recommend', [StaffLoanController::class, 'recommend'])->name('api.staff.loans.recommend');
        Route::post('/loan-applications/{id}/decision', [StaffLoanController::class, 'decide'])->name('api.staff.loans.decide');
        Route::get('/pending-requests', [CashierController::class, 'pendingRequests'])->name('api.staff.requests.index');
        Route::post('/pending-requests/deposits/{id}/confirm', [CashierController::class, 'confirmDeposit'])->name('api.staff.requests.deposit.confirm');
        Route::post('/pending-requests/deposits/{id}/reject', [CashierController::class, 'rejectDeposit'])->name('api.staff.requests.deposit.reject');
        Route::post('/pending-requests/repayments/{id}/confirm', [CashierController::class, 'confirmRepayment'])->name('api.staff.requests.repayment.confirm');
        Route::post('/pending-requests/repayments/{id}/reject', [CashierController::class, 'rejectRepayment'])->name('api.staff.requests.repayment.reject');
    });
});
