<?php

// Games / Matches feature routes. Owned by the games build.

use App\Http\Controllers\Api\GamesController;
use Illuminate\Support\Facades\Route;

Route::prefix('v2/games')->group(function () {
    // public
    Route::get('/', [GamesController::class, 'games']);
    Route::get('/matches', [GamesController::class, 'matches']);

    // authed match history (literal paths BEFORE /matches/{id})
    Route::middleware('jwt.auth')->group(function () {
        Route::get('/matches/history/me', [GamesController::class, 'myHistory']);
    });
    Route::get('/matches/history/user/{userId}', [GamesController::class, 'userHistory']);

    // public match detail / result
    Route::get('/matches/{id}', [GamesController::class, 'matchDetail']);
    Route::get('/matches/{id}/result', [GamesController::class, 'matchResult']);

    // authed match actions
    Route::middleware('jwt.auth')->group(function () {
        Route::get('/matches/{id}/room', [GamesController::class, 'room']);
        Route::post('/matches/{id}/check-join', [GamesController::class, 'checkJoin']);
        Route::post('/matches/{id}/join', [GamesController::class, 'join']);
        Route::post('/matches/{id}/leave', [GamesController::class, 'leave']);
        Route::post('/matches/{id}/ready', [GamesController::class, 'ready']);
        Route::patch('/matches/{id}/ready', [GamesController::class, 'ready']);
        Route::get('/matches/{id}/chat', [GamesController::class, 'chat']);
        Route::post('/matches/{id}/chat', [GamesController::class, 'sendChat']);
        Route::post('/matches/{id}/report', [GamesController::class, 'report']);
    });
});
