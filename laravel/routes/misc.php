<?php

// Notifications + Customer Support + App Settings routes.

use App\Http\Controllers\Api\AppSettingsController;
use App\Http\Controllers\Api\NotificationController;
use App\Http\Controllers\Api\SupportController;
use Illuminate\Support\Facades\Route;

// ---- Notifications ----
Route::prefix('v2/notifications')->middleware('jwt.auth')->group(function () {
    Route::get('/', [NotificationController::class, 'index']);
    Route::patch('/read-all', [NotificationController::class, 'markAllRead']);
    Route::patch('/{id}/read', [NotificationController::class, 'markRead'])->where('id', '[0-9]+');
});

// ---- Customer Support ----
Route::prefix('v2/customer-support')->group(function () {
    Route::get('/live-chat-settings', [SupportController::class, 'liveChatSettings']); // public

    Route::middleware('jwt.auth')->group(function () {
        Route::get('/conversation', [SupportController::class, 'conversation']);
        Route::post('/conversation', [SupportController::class, 'createConversation']);
        Route::get('/conversations/mine', [SupportController::class, 'myConversations']);
        Route::get('/player-unread-count', [SupportController::class, 'playerUnreadCount']);
        Route::patch('/conversation/mark-read', [SupportController::class, 'markRead']);
        Route::patch('/conversation/{conversationId}/mark-read', [SupportController::class, 'markReadConversation'])->where('conversationId', '[0-9]+');
        Route::get('/conversation/{conversationId}/messages', [SupportController::class, 'messages'])->where('conversationId', '[0-9]+');
        Route::post('/message', [SupportController::class, 'postMessage']);
        Route::patch('/conversation/{conversationId}/close', [SupportController::class, 'closeConversation'])->where('conversationId', '[0-9]+');
    });
});

// ---- App Settings ----
Route::prefix('v2/app-settings')->group(function () {
    Route::get('/oauth-public', [AppSettingsController::class, 'oauthPublic']); // public
    Route::get('/app-download', [AppSettingsController::class, 'appDownload']); // public
    Route::get('/site-notice', [AppSettingsController::class, 'siteNotice']); // public

    Route::middleware('jwt.auth')->group(function () {
        Route::get('/p1', [AppSettingsController::class, 'p1']);
        Route::get('/p2', [AppSettingsController::class, 'p2']);
    });
});
