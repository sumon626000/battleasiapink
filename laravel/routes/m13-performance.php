<?php

// Module 13 — Performance & smart storage. Owned by the M13 build.

use App\Http\Controllers\Api\M13\PerformanceAdminController;
use App\Http\Controllers\Api\M13\PerformanceController;
use App\Http\Middleware\M13HttpCache;
use Illuminate\Support\Facades\Route;

// ---- player ----
Route::middleware('jwt.auth')->group(function () {
    Route::get('v2/me/data-mode', [PerformanceController::class, 'show'])->middleware('throttle:60,1,m13-dm-get');
    Route::put('v2/me/data-mode', [PerformanceController::class, 'update'])->middleware('throttle:20,1,m13-dm-put');
});
// ---- public: sampled real-user web vitals (anonymous, route pattern only) ----
Route::post('v2/perf/vitals', [PerformanceController::class, 'vitals'])->middleware('throttle:30,1,m13-vitals');

// ---- admin ----
Route::middleware('jwt.admin')->prefix('v3/performance')->group(function () {
    Route::get('overview', [PerformanceAdminController::class, 'overview']);
    Route::get('jobs', [PerformanceAdminController::class, 'jobs']);
    Route::get('storage/files', [PerformanceAdminController::class, 'files']);
    Route::post('storage/scan', [PerformanceAdminController::class, 'scan']);
    Route::post('storage/restore', [PerformanceAdminController::class, 'restore']);
    Route::post('media/optimize', [PerformanceAdminController::class, 'optimize']);
    Route::post('media/optimize/restore', [PerformanceAdminController::class, 'optimizeRestore']);
    Route::post('cache/clear', [PerformanceAdminController::class, 'clearCache']);
    Route::post('lab-report', [PerformanceAdminController::class, 'labReport']);
});

// ---- HTTP caching for existing read endpoints (added here so no other module file is edited) ----
// public: viewer-independent → guests get Cache-Control public + ETag (+ server micro-cache); signed-in → private + ETag.
// revalidate: viewer-dependent / private → never publicly cacheable, ETag + 304 only.
(function () {
    $public = [
        'api/v3/public/dashboard', 'api/v2/settings/public', 'api/v2/covers/config', 'api/v2/app-settings/app-download',
        'api/v2/app-settings/oauth-public', 'api/v2/app-settings/site-notice', 'api/v2/feed/categories', 'api/v2/games',
        'api/v2/help/categories', 'api/v2/help/articles', 'api/v2/m01/config', 'api/v2/referral/config', 'api/v2/support/config',
        'api/v2/themes', 'api/v2/xp/levels', 'api/v2/wallet/config', 'api/v2/wallet/packages', 'api/v2/account/locations',
        'api/v3/shop/coins/public', 'api/v4/shop/coins/public', 'api/v4/shop/items',
        'api/v4/payments/business-wallets/public', 'api/v4/payments/payment-channels/public',
    ];
    $revalidate = [
        'api/v2/games/matches', 'api/v2/feed', 'api/v2/feed/explore', 'api/v2/notices/active', 'api/v2/users/leaderboard',
        'api/v2/notifications', 'api/v2/engagement/home', 'api/v2/social/reels',
    ];
    foreach (Route::getRoutes()->getRoutes() as $route) {
        if (! in_array('GET', $route->methods(), true)) {
            continue;
        }
        $uri = $route->uri();
        if (in_array($uri, $public, true)) {
            $route->middleware(M13HttpCache::class.':public');
        } elseif (in_array($uri, $revalidate, true)) {
            $route->middleware(M13HttpCache::class.':revalidate');
        }
    }
})();
