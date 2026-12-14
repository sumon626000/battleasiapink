<?php

// Wallet / Payments feature routes — owned by the wallet build.

use App\Http\Controllers\Api\PaymentsController;
use App\Http\Controllers\Api\WalletController;
use Illuminate\Support\Facades\Route;

// ---- player wallet (/api/v2/users) ----
Route::prefix('v2/users')->middleware('jwt.auth')->group(function () {
    Route::get('/withdrawable-amount', [WalletController::class, 'withdrawableAmount']);
    Route::get('/balance-history', [WalletController::class, 'balanceHistory']);
    Route::post('/tip', [WalletController::class, 'tip']);
    Route::get('/referrals', [WalletController::class, 'referrals']);
    Route::get('/referral-commissions', [WalletController::class, 'referralCommissions']);
    Route::get('/referral-stats', [WalletController::class, 'referralStats']);
    Route::get('/referral-settings', [WalletController::class, 'referralSettings']);
    Route::get('/premium/details', [WalletController::class, 'premiumDetails']);
    Route::post('/premium/activate', [WalletController::class, 'premiumActivate']);

    // transfer sub-group
    Route::get('/transfer/settings', [WalletController::class, 'transferSettings']);
    Route::post('/transfer', [WalletController::class, 'tip']);
    Route::get('/transfer/history', [WalletController::class, 'transferHistory']);
});

// ---- payments (/api/v4/payments) ----
Route::prefix('v4/payments')->group(function () {
    // public
    Route::get('/business-wallets/public', [PaymentsController::class, 'businessWalletsPublic']);
    Route::get('/payment-channels/public', [PaymentsController::class, 'paymentChannelsPublic']);
    Route::post('/coupons/apply', [PaymentsController::class, 'couponsApply']);

    // authed
    Route::middleware('jwt.auth')->group(function () {
        Route::post('/deposit-history/submit', [PaymentsController::class, 'depositSubmit']);
        Route::get('/deposit-history/my-history', [PaymentsController::class, 'depositMyHistory']);
        Route::get('/deposit-history/{id}', [PaymentsController::class, 'depositShow'])->where('id', '[0-9]+');

        Route::post('/withdrawal-history/submit', [PaymentsController::class, 'withdrawalSubmit']);
        Route::get('/withdrawal-history/my-history', [PaymentsController::class, 'withdrawalMyHistory']);
        Route::patch('/withdrawal-history/{id}/cancel', [PaymentsController::class, 'withdrawalCancel'])->where('id', '[0-9]+');
        Route::get('/withdrawal-history/{id}', [PaymentsController::class, 'withdrawalShow'])->where('id', '[0-9]+');
    });
});
