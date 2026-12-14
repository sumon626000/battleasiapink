<?php

// Module 11 — BAC Gaming Marketplace ("Gaming Shop" on shop.battleasia.gg). Player v2 + admin v3.
// The legacy BAC package shop (routes/shop.php: /v4/shop/items, /v3/shop/orders/*) is untouched (APK reads it).

use App\Http\Controllers\Api\M11\MarketAdminController;
use App\Http\Controllers\Api\M11\MarketController;
use Illuminate\Support\Facades\Route;

// Public catalogue (optional auth adds wishlist flags / balance)
Route::prefix('v2/market')->middleware('throttle:120,1,m11-pub')->group(function () {
    Route::get('/home', [MarketController::class, 'home']);
    Route::get('/products', [MarketController::class, 'products']);
    Route::get('/products/{slug}', [MarketController::class, 'product'])->where('slug', '[a-z0-9-]{1,120}');
    Route::get('/products/{slug}/reviews', [MarketController::class, 'reviews'])->where('slug', '[a-z0-9-]{1,120}');
    Route::get('/feed', [MarketController::class, 'feed']);
});

// Player (owner-scoped)
Route::prefix('v2/market')->middleware(['jwt.auth', 'throttle:120,1,m11-user'])->group(function () {
    Route::get('/prefill', [MarketController::class, 'prefill']);
    Route::post('/quote', [MarketController::class, 'quote']);
    Route::post('/orders', [MarketController::class, 'checkout']);
    Route::get('/orders', [MarketController::class, 'orders']);
    Route::get('/orders/{id}', [MarketController::class, 'order'])->where('id', '[A-Za-z0-9-]{1,30}');
    Route::post('/orders/{id}/cancel', [MarketController::class, 'cancel'])->whereNumber('id');
    Route::get('/orders/{id}/items/{itemId}/codes', [MarketController::class, 'codes'])->whereNumber('id')->whereNumber('itemId');
    Route::get('/orders/{id}/items/{itemId}/proof', [MarketController::class, 'proof'])->whereNumber('id')->whereNumber('itemId');
    Route::post('/orders/{id}/items/{itemId}/review', [MarketController::class, 'review'])->whereNumber('id')->whereNumber('itemId');
    Route::get('/wishlist', [MarketController::class, 'wishlist']);
    Route::post('/wishlist/{productId}', [MarketController::class, 'wish'])->whereNumber('productId');
    Route::delete('/wishlist/{productId}', [MarketController::class, 'wish'])->whereNumber('productId');
});

// Admin
Route::prefix('v3/market')->middleware('jwt.admin')->group(function () {
    Route::get('/meta', [MarketAdminController::class, 'meta']);
    Route::get('/overview', [MarketAdminController::class, 'overview']);

    Route::post('/categories', [MarketAdminController::class, 'categorySave']);
    Route::put('/categories/{id}', [MarketAdminController::class, 'categorySave'])->whereNumber('id');
    Route::delete('/categories/{id}', [MarketAdminController::class, 'categoryDelete'])->whereNumber('id');

    Route::get('/products', [MarketAdminController::class, 'products']);
    Route::post('/products', [MarketAdminController::class, 'productSave']);
    Route::get('/products/{id}', [MarketAdminController::class, 'product'])->whereNumber('id');
    Route::put('/products/{id}', [MarketAdminController::class, 'productSave'])->whereNumber('id');
    Route::post('/products/{id}/duplicate', [MarketAdminController::class, 'productDuplicate'])->whereNumber('id');
    Route::post('/products/{productId}/variants', [MarketAdminController::class, 'variantSave'])->whereNumber('productId');
    Route::put('/variants/{id}', [MarketAdminController::class, 'variantUpdate'])->whereNumber('id');
    Route::post('/variants/{id}/stock', [MarketAdminController::class, 'stockAdjust'])->whereNumber('id');
    Route::get('/variants/{id}/codes', [MarketAdminController::class, 'codes'])->whereNumber('id');
    Route::post('/variants/{id}/codes', [MarketAdminController::class, 'codesImport'])->whereNumber('id');
    Route::get('/variants/{id}/history', [MarketAdminController::class, 'history'])->whereNumber('id');
    Route::post('/codes/{id}/void', [MarketAdminController::class, 'codeVoid'])->whereNumber('id');
    Route::post('/media', [MarketAdminController::class, 'media']);

    Route::get('/suppliers', [MarketAdminController::class, 'suppliers']);
    Route::post('/suppliers', [MarketAdminController::class, 'supplierSave']);
    Route::put('/suppliers/{id}', [MarketAdminController::class, 'supplierSave'])->whereNumber('id');

    Route::get('/orders', [MarketAdminController::class, 'orders']);
    Route::get('/orders/export', [MarketAdminController::class, 'export']);
    Route::get('/orders/{id}', [MarketAdminController::class, 'order'])->where('id', '[A-Za-z0-9-]{1,30}');
    Route::post('/orders/{id}/claim', [MarketAdminController::class, 'claim'])->whereNumber('id');
    Route::post('/orders/{id}/assign', [MarketAdminController::class, 'assign'])->whereNumber('id');
    Route::post('/orders/{id}/release', [MarketAdminController::class, 'release'])->whereNumber('id');
    Route::post('/orders/{id}/reject-hold', [MarketAdminController::class, 'rejectHold'])->whereNumber('id');
    Route::post('/orders/{id}/action-required', [MarketAdminController::class, 'actionRequired'])->whereNumber('id');
    Route::post('/orders/{id}/note', [MarketAdminController::class, 'note'])->whereNumber('id');
    Route::post('/items/{id}/deliver', [MarketAdminController::class, 'deliver'])->whereNumber('id');
    Route::post('/items/{id}/fail', [MarketAdminController::class, 'fail'])->whereNumber('id');
    Route::get('/items/{id}/codes', [MarketAdminController::class, 'itemCodes'])->whereNumber('id');
    Route::get('/items/{id}/proof', [MarketAdminController::class, 'proof'])->whereNumber('id');

    Route::get('/reviews', [MarketAdminController::class, 'reviews']);
    Route::post('/reviews/{id}/status', [MarketAdminController::class, 'reviewStatus'])->whereNumber('id');
});
