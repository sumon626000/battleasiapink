<?php

// Module 02 — User color themes. Owned by the M02 build.

use App\Http\Controllers\Api\M02\ThemeController;
use Illuminate\Support\Facades\Route;

// ---- public: sanitised palette list + default (guests get the default and can pick locally) ----
Route::get('v2/themes', [ThemeController::class, 'index'])->middleware('throttle:120,1');

// ---- player ----
Route::middleware('jwt.auth')->group(function () {
    Route::get('v2/users/me/theme', [ThemeController::class, 'mine']);
    Route::put('v2/users/me/theme', [ThemeController::class, 'update'])->middleware('throttle:30,1');
});

// ---- admin (validated editor on top of the Settings Hub `themes` module) ----
Route::middleware('jwt.admin')->prefix('v3')->group(function () {
    Route::get('themes', [ThemeController::class, 'adminIndex']);
    Route::put('themes', [ThemeController::class, 'adminUpdate']);
});
