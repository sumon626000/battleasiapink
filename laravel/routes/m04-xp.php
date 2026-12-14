<?php

// Module 04 — Level & XP. Owned by the M04 build.

use App\Http\Controllers\Api\M04\XpAdminController;
use App\Http\Controllers\Api\M04\XpController;
use Illuminate\Support\Facades\Route;

// ---- public ----
Route::get('v2/xp/levels', [XpController::class, 'levels'])->middleware('throttle:120,1');
Route::get('v2/xp/users', [XpController::class, 'users'])->middleware('throttle:120,1');

// ---- player ----
Route::middleware('jwt.auth')->group(function () {
    Route::get('v2/xp/me', [XpController::class, 'me'])->middleware('throttle:120,1');
    Route::get('v2/xp/history', [XpController::class, 'history'])->middleware('throttle:120,1');
});

// ---- admin ----
Route::middleware('jwt.admin')->prefix('v3/xp')->group(function () {
    Route::get('config', [XpAdminController::class, 'config']);
    Route::put('config', [XpAdminController::class, 'updateConfig'])->middleware('throttle:30,1');
    Route::get('user', [XpAdminController::class, 'user']);
    Route::post('adjust', [XpAdminController::class, 'adjust'])->middleware('throttle:30,1');
    Route::get('history', [XpAdminController::class, 'history']);
    Route::get('leaderboard', [XpAdminController::class, 'leaderboard']);
});
