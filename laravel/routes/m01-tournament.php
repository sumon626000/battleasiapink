<?php

// Module 01 — Tournament & Match System (identities, room release, proof, disputes, points table / bracket).
// Rate limits are applied per user inside the controller (route throttle keys are per-IP and shared across routes).
// Existing /v2/games/* routes stay in routes/games.php (they call App\Support\M01\Tournament hooks).

use App\Http\Controllers\Api\M01\AdminTournamentController;
use App\Http\Controllers\Api\M01\TournamentController;
use Illuminate\Support\Facades\Route;

Route::prefix('v2/m01')->group(function () {
    // public
    Route::get('/config', [TournamentController::class, 'config']);
    Route::get('/matches/{id}/standings', [TournamentController::class, 'standings'])->whereNumber('id');
    Route::get('/series/{key}', [TournamentController::class, 'series'])->where('key', '[A-Za-z0-9_-]{1,64}');

    // player
    Route::middleware('jwt.auth')->group(function () {
        Route::get('/identities', [TournamentController::class, 'identities']);
        Route::post('/identities', [TournamentController::class, 'storeIdentity']);
        Route::put('/identities/{id}', [TournamentController::class, 'updateIdentity'])->whereNumber('id');
        Route::get('/proofs/mine', [TournamentController::class, 'myProofs']);
        Route::get('/matches/{id}/proof', [TournamentController::class, 'myProof'])->whereNumber('id');
        Route::post('/matches/{id}/proof', [TournamentController::class, 'submitProof'])->whereNumber('id');
        Route::post('/matches/{id}/dispute', [TournamentController::class, 'openDispute'])->whereNumber('id');
    });
});

Route::prefix('v3/m01')->middleware('jwt.admin')->group(function () {
    Route::get('/proofs', [AdminTournamentController::class, 'proofs']);
    Route::get('/proofs/{id}', [AdminTournamentController::class, 'proof'])->whereNumber('id');
    Route::post('/proofs/{id}/verify', [AdminTournamentController::class, 'verify'])->whereNumber('id');
    Route::post('/proofs/{id}/reject', [AdminTournamentController::class, 'reject'])->whereNumber('id');
    Route::get('/matches/{id}/standings', [AdminTournamentController::class, 'standings'])->whereNumber('id');
    Route::put('/matches/{id}/teams', [AdminTournamentController::class, 'teams'])->whereNumber('id');
    Route::post('/matches/{id}/end', [AdminTournamentController::class, 'endMatch'])->whereNumber('id');
    Route::get('/identities', [AdminTournamentController::class, 'identities']);
    Route::put('/identities/{id}', [AdminTournamentController::class, 'updateIdentity'])->whereNumber('id');
    Route::post('/identities/{id}/verify', [AdminTournamentController::class, 'verifyIdentity'])->whereNumber('id');
    Route::post('/identities/{id}/reject', [AdminTournamentController::class, 'rejectIdentity'])->whereNumber('id');
    Route::get('/disputes', [AdminTournamentController::class, 'disputes']);
});
