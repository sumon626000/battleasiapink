<?php

// Module 12 — Advanced profile cover photo system. Owned by the M12 build.

use App\Http\Controllers\Api\M12\CoverAdminController;
use App\Http\Controllers\Api\M12\CoverController;
use Illuminate\Support\Facades\Route;

// ---- public ----
Route::get('v2/covers/profile/{userId}', [CoverController::class, 'forProfile'])->middleware('throttle:240,1');
Route::get('v2/covers/config', [CoverController::class, 'config'])->middleware('throttle:120,1');

// ---- player ----
Route::middleware('jwt.auth')->prefix('v2/covers')->group(function () {
    Route::get('/', [CoverController::class, 'index'])->middleware('throttle:120,1');
    Route::get('categories', [CoverController::class, 'categories']);
    Route::get('me', [CoverController::class, 'me'])->middleware('throttle:120,1');
    Route::put('me', [CoverController::class, 'select'])->middleware('throttle:30,1');
    Route::get('purchases', [CoverController::class, 'purchases']);
    Route::get('uploads', [CoverController::class, 'uploads']);
    Route::post('uploads', [CoverController::class, 'upload'])->middleware('throttle:10,1');
    Route::get('uploads/{id}/image', [CoverController::class, 'image'])->where('id', '[0-9]+')->middleware('throttle:240,1');
    Route::delete('uploads/{id}', [CoverController::class, 'withdraw'])->where('id', '[0-9]+');
    Route::post('report', [CoverController::class, 'report'])->middleware('throttle:10,1');
    Route::post('{id}/purchase', [CoverController::class, 'purchase'])->where('id', '[0-9]+')->middleware('throttle:20,1');
    Route::post('{id}/claim', [CoverController::class, 'claim'])->where('id', '[0-9]+')->middleware('throttle:30,1');
    Route::post('{id}/favorite', [CoverController::class, 'favorite'])->where('id', '[0-9]+')->middleware('throttle:60,1');
    Route::delete('{id}/favorite', [CoverController::class, 'favorite'])->where('id', '[0-9]+')->middleware('throttle:60,1');
});

// ---- admin ----
Route::middleware('jwt.admin')->prefix('v3/covers')->group(function () {
    Route::get('overview', [CoverAdminController::class, 'overview']);
    Route::get('categories', [CoverAdminController::class, 'categories']);
    Route::post('categories', [CoverAdminController::class, 'saveCategory']);
    Route::put('categories/{id}', [CoverAdminController::class, 'saveCategory'])->where('id', '[0-9]+');
    Route::post('categories/{id}/archive', [CoverAdminController::class, 'archiveCategory'])->where('id', '[0-9]+');
    Route::get('items', [CoverAdminController::class, 'items']);
    Route::post('items', [CoverAdminController::class, 'saveItem'])->middleware('throttle:60,1');
    Route::post('items/bulk', [CoverAdminController::class, 'bulk']);
    Route::post('items/{id}', [CoverAdminController::class, 'saveItem'])->where('id', '[0-9]+')->middleware('throttle:60,1');
    Route::post('items/{id}/archive', [CoverAdminController::class, 'archiveItem'])->where('id', '[0-9]+');
    Route::get('uploads', [CoverAdminController::class, 'uploads']);
    Route::get('uploads/{id}/image', [CoverAdminController::class, 'uploadImage'])->where('id', '[0-9]+');
    Route::post('uploads/{id}/moderate', [CoverAdminController::class, 'moderate'])->where('id', '[0-9]+');
    Route::get('reports', [CoverAdminController::class, 'reports']);
    Route::get('entitlements', [CoverAdminController::class, 'entitlements']);
    Route::post('entitlements', [CoverAdminController::class, 'grant'])->middleware('throttle:60,1');
    Route::post('entitlements/{id}/revoke', [CoverAdminController::class, 'revoke'])->where('id', '[0-9]+');
    Route::get('purchases', [CoverAdminController::class, 'purchases']);
    Route::post('purchases/{id}/refund', [CoverAdminController::class, 'refund'])->where('id', '[0-9]+')->middleware('throttle:30,1');
});
