<?php

// Module 20 — Command Center, Analytics & Fraud (admin only, jwt.admin + permission checks in the controllers).

use App\Http\Controllers\Api\M20\AnalyticsController;
use App\Http\Controllers\Api\M20\CommandCenterController;
use App\Http\Controllers\Api\M20\FraudController;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;

// Named per-admin limiters (plain throttle:N,1 shares one IP-keyed counter with every other route).
$m20Key = fn (Request $r) => 'm20:'.($r->attributes->get('userId') ?: $r->ip());
RateLimiter::for('m20-read', fn (Request $r) => Limit::perMinute(240)->by($m20Key($r).':read'));
RateLimiter::for('m20-write', fn (Request $r) => Limit::perMinute(40)->by($m20Key($r).':write'));
RateLimiter::for('m20-heavy', fn (Request $r) => Limit::perMinute(10)->by($m20Key($r).':heavy'));

Route::middleware(['jwt.admin', 'throttle:m20-read'])->group(function () {
    Route::get('v3/command-center', [CommandCenterController::class, 'show']);

    Route::prefix('v3/analytics')->group(function () {
        Route::get('/options', [AnalyticsController::class, 'options']);
        Route::get('/overview', [AnalyticsController::class, 'overview']);
        Route::get('/series', [AnalyticsController::class, 'series']);
        Route::get('/funnel', [AnalyticsController::class, 'funnel']);
        Route::get('/cohorts', [AnalyticsController::class, 'cohorts']);
        Route::get('/revenue', [AnalyticsController::class, 'revenue']);
        Route::get('/roi', [AnalyticsController::class, 'roi']);
        Route::get('/verify', [AnalyticsController::class, 'verify']);
        Route::get('/export', [AnalyticsController::class, 'export'])->middleware('throttle:m20-heavy');
        Route::post('/rollup', [AnalyticsController::class, 'rollup'])->middleware('throttle:m20-heavy');
    });

    Route::prefix('v3/fraud')->group(function () {
        Route::get('/queue', [FraudController::class, 'queue']);
        Route::post('/rescore', [FraudController::class, 'rescoreAll'])->middleware('throttle:m20-heavy');
        Route::get('/staff', [FraudController::class, 'staff']);
        Route::get('/users/{id}', [FraudController::class, 'user'])->whereNumber('id');
        Route::get('/users/{id}/graph', [FraudController::class, 'graph'])->whereNumber('id');
        Route::get('/cases', [FraudController::class, 'cases']);
        Route::post('/cases', [FraudController::class, 'openCase'])->middleware('throttle:m20-write');
        Route::get('/cases/{id}', [FraudController::class, 'showCase'])->whereNumber('id');
        Route::patch('/cases/{id}', [FraudController::class, 'update'])->whereNumber('id');
        Route::post('/cases/{id}/notes', [FraudController::class, 'note'])->whereNumber('id');
        Route::post('/cases/{id}/actions', [FraudController::class, 'act'])->whereNumber('id')->middleware('throttle:m20-write');
    });
});
