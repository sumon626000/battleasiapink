<?php

// Module 06 — Global BAC Coin & Wallet: calculator, currencies/channels/packages, timeline, receipts (player v2) and
// currencies/rates, channels, packages, promo codes, holds, transaction search/export, reconciliation (admin v3).
// The money-moving endpoints stay on their legacy paths (routes/wallet.php, routes/admin.php) and delegate to
// App\Support\M06\Ops / AdminOps.

use App\Http\Controllers\Api\M06\AdminWalletController;
use App\Http\Controllers\Api\M06\WalletHubController;
use Illuminate\Support\Facades\Route;

// Public (optional auth for per-user package limits / coupon checks)
Route::prefix('v2/wallet')->middleware('throttle:120,1')->group(function () {
    Route::get('/config', [WalletHubController::class, 'config']);
    Route::get('/packages', [WalletHubController::class, 'packages']);
    Route::post('/quote', [WalletHubController::class, 'quote'])->middleware('throttle:60,1');
});

// Player (owner-scoped)
Route::prefix('v2/wallet')->middleware(['jwt.auth', 'throttle:120,1'])->group(function () {
    Route::match(['get', 'post'], '/payout-accounts', \App\Http\Controllers\Api\M06\PayoutAccounts::class)->middleware('throttle:30,1');
    Route::get('/summary', [WalletHubController::class, 'summary']);
    Route::get('/timeline', [WalletHubController::class, 'timeline']);
    Route::get('/receipts/{kind}/{id}', [WalletHubController::class, 'receipt'])->whereIn('kind', ['deposit', 'withdrawal', 'transfer', 'order', 'balance', 'market'])->whereNumber('id');
});

// Admin
Route::prefix('v3/wallet')->middleware('jwt.admin')->group(function () {
    Route::get('/overview', [AdminWalletController::class, 'overview']);
    Route::get('/reconcile', [AdminWalletController::class, 'reconcile']);

    Route::get('/currencies', [AdminWalletController::class, 'currencies']);
    Route::post('/currencies', [AdminWalletController::class, 'currencyStore']);
    Route::put('/currencies/{id}', [AdminWalletController::class, 'currencyUpdate'])->whereNumber('id');
    Route::get('/currencies/{code}/rates', [AdminWalletController::class, 'rateHistory'])->where('code', '[A-Za-z0-9]{2,10}');
    Route::post('/currencies/{code}/rates', [AdminWalletController::class, 'rateStore'])->where('code', '[A-Za-z0-9]{2,10}');
    Route::post('/rates/refresh', [AdminWalletController::class, 'fxRefresh']);

    Route::get('/channels', [AdminWalletController::class, 'channels']);
    Route::post('/channels', [AdminWalletController::class, 'channelStore']);
    Route::put('/channels/{id}', [AdminWalletController::class, 'channelUpdate'])->whereNumber('id');

    Route::get('/packages', [AdminWalletController::class, 'packages']);
    Route::post('/packages', [AdminWalletController::class, 'packageStore']);
    Route::put('/packages/{id}', [AdminWalletController::class, 'packageUpdate'])->whereNumber('id');

    Route::get('/promo-codes', [AdminWalletController::class, 'promoCodes']);
    Route::post('/promo-codes', [AdminWalletController::class, 'promoStore']);
    Route::put('/promo-codes/{id}', [AdminWalletController::class, 'promoUpdate'])->whereNumber('id');
    Route::get('/promo-codes/{id}/redemptions', [AdminWalletController::class, 'promoRedemptions'])->whereNumber('id');

    Route::get('/holds', [AdminWalletController::class, 'holds']);
    Route::get('/holds/{id}', [AdminWalletController::class, 'holdShow'])->whereNumber('id');
    Route::post('/holds/{id}/release', [AdminWalletController::class, 'holdRelease'])->whereNumber('id');
    Route::post('/holds/{id}/reject', [AdminWalletController::class, 'holdReject'])->whereNumber('id');

    Route::get('/transactions', [AdminWalletController::class, 'transactions']);
    Route::get('/transactions/export', [AdminWalletController::class, 'export']);
    Route::get('/receipts/{kind}/{id}', [AdminWalletController::class, 'receipt'])->whereIn('kind', ['deposit', 'withdrawal', 'transfer', 'order', 'balance', 'market'])->whereNumber('id');
});

Route::prefix('v2/wallet/agent')->middleware(['jwt.auth','throttle:30,1,agent-user-'])->group(function () {
    Route::post('/apply', [\App\Http\Controllers\Api\M06\AgentDesk::class,'apply'])->middleware('throttle:5,1,agent-apply-');
    Route::get('/desk', [\App\Http\Controllers\Api\M06\AgentDesk::class,'player']);
    Route::match(['get','post'],'/manual',[\App\Http\Controllers\Api\M06\AgentManual::class,'player'])->middleware('throttle:20,1,manual-player-');
    Route::post('/desk', [\App\Http\Controllers\Api\M06\AgentDesk::class,'player']);
    Route::get('/', [\App\Http\Controllers\Api\M06\AgentController::class,'profile']);
});
Route::prefix('v3/wallet/agents')->middleware(['jwt.admin','throttle:60,1,agent-admin-'])->group(function () {
    Route::get('/desk', [\App\Http\Controllers\Api\M06\AgentDesk::class,'admin']);
    Route::match(['get','post'],'/manual',[\App\Http\Controllers\Api\M06\AgentManual::class,'admin'])->middleware('throttle:20,1,manual-admin-');
    Route::post('/desk', [\App\Http\Controllers\Api\M06\AgentDesk::class,'admin']);
    Route::get('/', [\App\Http\Controllers\Api\M06\AgentController::class,'index']);
    Route::post('/', [\App\Http\Controllers\Api\M06\AgentController::class,'assign'])->middleware('throttle:10,1,agent-assign-');
    Route::post('/{id}', [\App\Http\Controllers\Api\M06\AgentController::class,'review'])->whereNumber('id');
});

if (app()->environment(['local','testing'])) {
    Route::match(['get','post'],'v3/wallet/gateway-trials',[\App\Http\Controllers\Api\M06\GatewayTrial::class,'handle'])
        ->middleware(['jwt.admin','throttle:30,1,gateway-trial-']);
}
