<?php

// Module 03 (Missions & Rewards) + Module 05 (Spin Wheel). Owned by the M03/M05 build.

use App\Http\Controllers\Api\M03\MissionsAdminController;
use App\Http\Controllers\Api\M03\MissionsController;
use App\Http\Controllers\Api\M05\SpinAdminController;
use App\Http\Controllers\Api\M05\SpinController;
use Illuminate\Support\Facades\Route;

// Named limiters (m03-read / m03-claim / m05-play) are registered in App\Support\M03\RateLimits (AppServiceProvider::boot).

// ---- player ----
Route::middleware('jwt.auth')->group(function () {
    Route::get('v2/missions', [MissionsController::class, 'index'])->middleware('throttle:m03-read');
    Route::get('v2/missions/rewards', [MissionsController::class, 'rewards'])->middleware('throttle:m03-read');
    Route::post('v2/missions/{id}/claim', [MissionsController::class, 'claim'])->whereNumber('id')->middleware('throttle:m03-claim');

    Route::get('v2/spin', [SpinController::class, 'show'])->middleware('throttle:m03-read');
    Route::post('v2/spin/play', [SpinController::class, 'play'])->middleware('throttle:m05-play');
    Route::post('v2/spin/later', [SpinController::class, 'later'])->middleware('throttle:m05-play');
});

// ---- admin ----
Route::middleware('jwt.admin')->prefix('v3/missions')->group(function () {
    Route::get('meta', [MissionsAdminController::class, 'meta']);
    Route::get('budgets', [MissionsAdminController::class, 'budgets']);
    Route::get('grants', [MissionsAdminController::class, 'grants']);
    Route::get('claims', [MissionsAdminController::class, 'claims']);
    Route::post('claims/{id}/approve', [MissionsAdminController::class, 'approve'])->whereNumber('id')->middleware('throttle:60,1');
    Route::post('claims/{id}/reject', [MissionsAdminController::class, 'reject'])->whereNumber('id')->middleware('throttle:60,1');
    Route::get('/', [MissionsAdminController::class, 'index']);
    Route::post('/', [MissionsAdminController::class, 'store'])->middleware('throttle:60,1');
    Route::put('{id}', [MissionsAdminController::class, 'update'])->whereNumber('id')->middleware('throttle:60,1');
    Route::post('{id}/pause', [MissionsAdminController::class, 'pause'])->whereNumber('id');
    Route::post('{id}/resume', [MissionsAdminController::class, 'resume'])->whereNumber('id');
    Route::delete('{id}', [MissionsAdminController::class, 'destroy'])->whereNumber('id');
});
Route::middleware('jwt.admin')->prefix('v3/spin')->group(function () {
    Route::get('segments', [SpinAdminController::class, 'segments']);
    Route::post('segments', [SpinAdminController::class, 'store'])->middleware('throttle:60,1');
    Route::put('segments/order', [SpinAdminController::class, 'reorder']);
    Route::put('segments/{id}', [SpinAdminController::class, 'update'])->whereNumber('id')->middleware('throttle:60,1');
    Route::delete('segments/{id}', [SpinAdminController::class, 'destroy'])->whereNumber('id');
    Route::get('history', [SpinAdminController::class, 'history']);
    Route::get('stats', [SpinAdminController::class, 'stats']);
    Route::post('grant', [SpinAdminController::class, 'grant'])->middleware('throttle:30,1');
});
