<?php

// Profile / Users feature routes. Owned by the profile build.

use App\Http\Controllers\Api\UserController;
use Illuminate\Support\Facades\Route;

Route::prefix('v2/users')->group(function () {
    // ---- authenticated (literal /me/* and listing paths first) ----
    Route::middleware('jwt.auth')->group(function () {
        Route::put('/me', [UserController::class, 'updateMe']);
        Route::post('/me/presence', [UserController::class, 'presence']);
        Route::post('/me/push-token', [UserController::class, 'pushToken']);
        Route::post('/me/kyc', [UserController::class, 'submitKyc']);
        Route::get('/me/followers', [UserController::class, 'myFollowers']);
        Route::get('/me/following', [UserController::class, 'myFollowing']);
        Route::get('/suggested-follows', [UserController::class, 'suggestedFollows']);
        Route::get('/match-history', [UserController::class, 'myMatchHistory']);
    });

    // ---- public literal paths (must precede /{id}) ----
    Route::get('/by-username/{username}', [UserController::class, 'byUsername']);
    Route::get('/leaderboard', [UserController::class, 'leaderboard']);

    // ---- authenticated wildcard actions ----
    Route::middleware('jwt.auth')->group(function () {
        Route::post('/{id}/follow', [UserController::class, 'follow']);
        Route::delete('/{id}/follow', [UserController::class, 'unfollow']);
        Route::post('/{id}/block', [UserController::class, 'block']);
        Route::delete('/{id}/block', [UserController::class, 'unblock']);
        Route::get('/{id}/mutual-followers', [UserController::class, 'mutualFollowers']);
    });

    // ---- public wildcard (defined last) ----
    Route::get('/{id}/recent-follows', [UserController::class, 'recentFollows']);
    Route::get('/{id}/followers', [UserController::class, 'followers']);
    Route::get('/{id}/following', [UserController::class, 'following']);
    Route::get('/{userId}/match-history', [UserController::class, 'userMatchHistory'])
        ->where('userId', '[0-9]+');
    Route::get('/{id}', [UserController::class, 'showPublic'])->where('id', '[0-9]+');
});
