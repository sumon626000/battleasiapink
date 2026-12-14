<?php

// Admin panel routes (served by admin.battleasia.gg). Owned by the admin build.

use App\Http\Controllers\Api\Admin\AuthController;
use App\Http\Controllers\Api\Admin\DashboardController;
use App\Http\Controllers\Api\Admin\MatchController;
use App\Http\Controllers\Api\Admin\NotificationController;
use App\Http\Controllers\Api\Admin\PaymentController;
use App\Http\Controllers\Api\Admin\RoleController;
use App\Http\Controllers\Api\Admin\UserController;
use Illuminate\Support\Facades\Route;

// ---- Admin auth (public signin) ----
Route::prefix('v3/users/auth')->group(function () {
    Route::post('/signin', [AuthController::class, 'signin']);
    Route::post('/refresh', [AuthController::class, 'refresh']);
    Route::post('/logout', [AuthController::class, 'logout']);
    Route::middleware('jwt.admin')->group(function () {
        Route::post('/verify-password', [AuthController::class, 'verifyPassword']);
        Route::get('/me', [AuthController::class, 'me']);
        Route::patch('/profile', [AuthController::class, 'profile']);
    });
});

// ---- Public dashboard (player site) ----
Route::get('v3/public/dashboard', [DashboardController::class, 'publicDashboard']);

// ---- Admin-only (jwt.admin) ----
Route::middleware('jwt.admin')->group(function () {
    Route::get('v3/dashboard', [DashboardController::class, 'dashboard']);

    // Roles & permissions (literal — before /v3/users/{id})
    Route::get('v3/users/permissions', [RoleController::class, 'permissions']);
    Route::prefix('v3/users/roles')->group(function () {
        Route::get('/', [RoleController::class, 'index']);
        Route::post('/', [RoleController::class, 'store']);
        Route::get('/{id}', [RoleController::class, 'show'])->where('id', '[0-9]+');
        Route::put('/{id}', [RoleController::class, 'update'])->where('id', '[0-9]+');
        Route::delete('/{id}', [RoleController::class, 'destroy'])->where('id', '[0-9]+');
    });

    // Users management
    Route::prefix('v3/users')->group(function () {
        Route::get('/', [UserController::class, 'index']);
        Route::post('/', [UserController::class, 'store']);
        Route::get('/{id}', [UserController::class, 'show'])->where('id', '[0-9]+');
        Route::put('/{id}', [UserController::class, 'update'])->where('id', '[0-9]+');
        Route::patch('/{id}/status', [UserController::class, 'setStatus'])->where('id', '[0-9]+');
        Route::patch('/{id}/balance', [UserController::class, 'adjustBalance'])->where('id', '[0-9]+');
        Route::delete('/{id}', [UserController::class, 'destroy'])->where('id', '[0-9]+');
    });

    // Notifications
    Route::prefix('v3/notifications')->group(function () {
        Route::get('/', [NotificationController::class, 'index']);
        Route::post('/', [NotificationController::class, 'store']);
    });

    // Games & matches admin
    Route::prefix('v3/games')->group(function () {
        Route::get('/list', [MatchController::class, 'games']);
        Route::post('/list', [MatchController::class, 'storeGame']);
        Route::get('/list/{id}', [MatchController::class, 'showGame'])->where('id', '[0-9]+');
        Route::put('/list/{id}', [MatchController::class, 'updateGame'])->where('id', '[0-9]+');
        Route::delete('/list/{id}', [MatchController::class, 'destroyGame'])->where('id', '[0-9]+');

        Route::get('/matches', [MatchController::class, 'matches']);
        Route::post('/matches', [MatchController::class, 'storeMatch']);
        Route::get('/matches/{id}', [MatchController::class, 'showMatch'])->where('id', '[0-9]+');
        Route::put('/matches/{id}', [MatchController::class, 'updateMatch'])->where('id', '[0-9]+');
        Route::delete('/matches/{id}', [MatchController::class, 'destroyMatch'])->where('id', '[0-9]+');
        Route::get('/matches/{id}/participants', [MatchController::class, 'participants'])->where('id', '[0-9]+');
        Route::put('/matches/{id}/results', [MatchController::class, 'setResults'])->where('id', '[0-9]+');
        Route::put('/matches/{id}/entries', [MatchController::class, 'entries'])->where('id', '[0-9]+');
        Route::post('/matches/{id}/distribute-winnings', [MatchController::class, 'distributeWinnings'])->where('id', '[0-9]+');
        Route::post('/matches/{id}/refund', [MatchController::class, 'refund'])->where('id', '[0-9]+');
    });

    // Payments admin
    Route::prefix('v4/payments')->group(function () {
        Route::get('/deposit-history/statistics', [PaymentController::class, 'depositStatistics']);
        Route::get('/deposit-history/pending', [PaymentController::class, 'depositsPending']);
        Route::get('/deposit-history', [PaymentController::class, 'deposits']);
        Route::patch('/deposit-history/{id}/approve', [PaymentController::class, 'approveDeposit'])->where('id', '[0-9]+');
        Route::patch('/deposit-history/{id}/reject', [PaymentController::class, 'rejectDeposit'])->where('id', '[0-9]+');

        Route::get('/withdrawal-history/stats', [PaymentController::class, 'withdrawalStats']);
        Route::get('/withdrawal-history', [PaymentController::class, 'withdrawals']);
        Route::patch('/withdrawal-history/{id}/approve', [PaymentController::class, 'approveWithdrawal'])->where('id', '[0-9]+');
        Route::patch('/withdrawal-history/{id}/complete', [PaymentController::class, 'completeWithdrawal'])->where('id', '[0-9]+');
        Route::patch('/withdrawal-history/{id}/reject', [PaymentController::class, 'rejectWithdrawal'])->where('id', '[0-9]+');

        Route::get('/balance-histories', [PaymentController::class, 'balanceHistories']);

        Route::get('/payment-channels', [PaymentController::class, 'channels']);
        Route::get('/payment-channels/{id}', [PaymentController::class, 'channelShow'])->where('id', '[0-9]+');
        Route::post('/payment-channels', [PaymentController::class, 'channelStore']);
        Route::put('/payment-channels/{id}', [PaymentController::class, 'channelUpdate'])->where('id', '[0-9]+');
        Route::patch('/payment-channels/{id}/toggle', [PaymentController::class, 'channelToggle'])->where('id', '[0-9]+');
        Route::delete('/payment-channels/{id}', [PaymentController::class, 'channelDestroy'])->where('id', '[0-9]+');

        Route::get('/business-wallets', [PaymentController::class, 'wallets']);
        Route::get('/business-wallets/{id}', [PaymentController::class, 'walletShow'])->where('id', '[0-9]+');
        Route::post('/business-wallets', [PaymentController::class, 'walletStore']);
        Route::put('/business-wallets/{id}', [PaymentController::class, 'walletUpdate'])->where('id', '[0-9]+');
        Route::patch('/business-wallets/{id}/toggle', [PaymentController::class, 'walletToggle'])->where('id', '[0-9]+');
        Route::delete('/business-wallets/{id}', [PaymentController::class, 'walletDestroy'])->where('id', '[0-9]+');
    });
});
