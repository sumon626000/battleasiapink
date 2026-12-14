<?php

use App\Http\Controllers\Api\EngagementController;
use Illuminate\Support\Facades\Route;

Route::prefix('v2/engagement')->middleware('jwt.auth')->group(function () {
    Route::get('/home', [EngagementController::class, 'home']);
    Route::get('/badges', [EngagementController::class, 'badges']);
    Route::post('/spin', [EngagementController::class, 'spin']);

    Route::post('/streak/claim', [EngagementController::class, 'claimStreak']);
    Route::post('/weekly/claim', [EngagementController::class, 'claimWeekly']);
    Route::post('/season/claim', [EngagementController::class, 'claimSeason']);
    Route::post('/share/claim', [EngagementController::class, 'claimShare']);
    Route::get('/share/{matchId}', [EngagementController::class, 'shareStatus']);
    Route::post('/welcome/claim/{key}', [EngagementController::class, 'claimWelcome']);
    Route::post('/offers/{offerId}/claim', [EngagementController::class, 'claimOffer']);
    Route::post('/referral/claim/{key}', [EngagementController::class, 'claimReferral']);

    // Squad
    Route::get('/squad/chat', [EngagementController::class, 'squadChat']);
    Route::post('/squad/chat', [EngagementController::class, 'squadChatSend']);
    Route::post('/squad/create', [EngagementController::class, 'squadCreate']);
    Route::post('/squad/join', [EngagementController::class, 'squadJoin']);
    Route::post('/squad/leave', [EngagementController::class, 'squadLeave']);
    Route::post('/squad/claim', [EngagementController::class, 'squadClaim']);

    // Mission claim (keep last — generic {progressId})
    Route::post('/claim/{progressId}', [EngagementController::class, 'claimMission']);
});
