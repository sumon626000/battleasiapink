<?php

// Admin engagement routes (missions, badges, claim offers, settings).
use App\Http\Controllers\Api\Admin\AdminEngagementController;
use Illuminate\Support\Facades\Route;

Route::prefix('v3/engagement')->middleware('jwt.admin')->group(function () {
    Route::get('/missions', [AdminEngagementController::class, 'missionsIndex']);
    Route::post('/missions', [AdminEngagementController::class, 'missionsStore']);
    Route::put('/missions/{id}', [AdminEngagementController::class, 'missionsUpdate'])->whereNumber('id');
    Route::patch('/missions/{id}', [AdminEngagementController::class, 'missionsUpdate'])->whereNumber('id');
    Route::delete('/missions/{id}', [AdminEngagementController::class, 'missionsDestroy'])->whereNumber('id');

    Route::get('/badges', [AdminEngagementController::class, 'badgesIndex']);
    Route::post('/badges', [AdminEngagementController::class, 'badgesStore']);
    Route::put('/badges/{id}', [AdminEngagementController::class, 'badgesUpdate'])->whereNumber('id');
    Route::patch('/badges/{id}', [AdminEngagementController::class, 'badgesUpdate'])->whereNumber('id');
    Route::delete('/badges/{id}', [AdminEngagementController::class, 'badgesDestroy'])->whereNumber('id');

    Route::get('/offers', [AdminEngagementController::class, 'offersIndex']);
    Route::post('/offers', [AdminEngagementController::class, 'offersStore']);
    Route::put('/offers/{id}', [AdminEngagementController::class, 'offersUpdate'])->whereNumber('id');
    Route::patch('/offers/{id}', [AdminEngagementController::class, 'offersUpdate'])->whereNumber('id');
    Route::delete('/offers/{id}', [AdminEngagementController::class, 'offersDestroy'])->whereNumber('id');

    Route::get('/settings', [AdminEngagementController::class, 'settingsGet']);
    Route::put('/settings', [AdminEngagementController::class, 'settingsPut']);
});
