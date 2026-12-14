<?php

// Shop feature routes — owned by the shop build.
use App\Http\Controllers\Api\ShopController;
use Illuminate\Support\Facades\Route;

// Public catalogue (BAC packages)
Route::prefix('v4/shop/items')->group(function () {
    Route::get('/', [ShopController::class, 'items']);
    Route::get('/{id}', [ShopController::class, 'item'])->whereNumber('id');

    // Admin CUD (BacShopPage)
    Route::middleware('jwt.admin')->group(function () {
        Route::post('/', [ShopController::class, 'storeItem']);
        Route::put('/{id}', [ShopController::class, 'updateItem'])->whereNumber('id');
        Route::delete('/{id}', [ShopController::class, 'destroyItem'])->whereNumber('id');
    });
});

// Coin rates (region / currency / rate per 1 BAC) — Node shape, not packages.
Route::get('v4/shop/coins/public', [ShopController::class, 'coinRatesPublic']);
Route::get('v3/shop/coins/public', [ShopController::class, 'coinRatesPublic']);
Route::prefix('v4/shop/coins')->middleware('jwt.admin')->group(function () {
    Route::get('/', [ShopController::class, 'coinRates']);
    Route::post('/', [ShopController::class, 'storeCoinRate']);
    Route::put('/{id}', [ShopController::class, 'updateCoinRate'])->whereNumber('id');
    Route::delete('/{id}', [ShopController::class, 'destroyCoinRate'])->whereNumber('id');
});

// Authed orders
Route::middleware('jwt.auth')->group(function () {
    Route::post('v3/shop/orders/checkout', [ShopController::class, 'checkout']);
    Route::get('v3/shop/orders/me', [ShopController::class, 'myOrders']);
});
