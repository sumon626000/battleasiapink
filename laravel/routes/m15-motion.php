<?php

// Module 15 — Global Live Data & Motion System. Owned by the M15 build.

use App\Http\Controllers\Api\M15\LiveController;
use Illuminate\Support\Facades\Route;

// ---- public ---- (generous per-IP limits: carrier NAT puts many players behind one IP; both are cheap/cached)
Route::get('v2/time', [LiveController::class, 'time'])->middleware('throttle:240,1,m15-time');
Route::get('v2/live/summary', [LiveController::class, 'summary'])->middleware('throttle:600,1,m15-live');

// ---- player ----
Route::middleware(['jwt.auth', 'throttle:12,1,m15-hb'])->group(function () {
    Route::post('v2/presence/heartbeat', [LiveController::class, 'heartbeat']);
});
