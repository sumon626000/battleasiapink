<?php

// Admin customer-support inbox + Coingo gateway stubs. Owned by this build.
// NOTE: the thread view/reply/close routes below intentionally re-register the player paths
// AFTER misc.php so a single handler serves both roles (admin-or-owner branch inside).
use App\Http\Controllers\Api\Admin\AdminSupportController;
use Illuminate\Support\Facades\Route;

Route::prefix('v2/customer-support')->group(function () {
    // Admin-only inbox endpoints (genuinely new paths).
    Route::middleware('jwt.admin')->group(function () {
        Route::get('/conversations', [AdminSupportController::class, 'conversations']);
        Route::get('/conversations/unread-count', [AdminSupportController::class, 'unreadCount']);
        Route::put('/live-chat-settings', [AdminSupportController::class, 'updateLiveChatSettings']);
    });

    // Shared thread routes — override misc.php so admins can act on any ticket while
    // players keep their own-conversation behaviour (branch lives in the controller).
    Route::middleware('jwt.auth')->group(function () {
        Route::get('/conversation/{conversationId}/messages', [AdminSupportController::class, 'messages'])->where('conversationId', '[0-9]+');
        Route::post('/message', [AdminSupportController::class, 'postMessage']);
        Route::patch('/conversation/{conversationId}/close', [AdminSupportController::class, 'close'])->where('conversationId', '[0-9]+');
    });
});

// Coingo automated gateway (intentionally disabled — manual review only).
Route::prefix('v4/payments/coingo')->middleware('jwt.auth')->group(function () {
    Route::get('/capabilities', [AdminSupportController::class, 'coingoCapabilities']);
    Route::post('/payout', [AdminSupportController::class, 'coingoPayout']);
    Route::get('/payout/{merchantSerialNo}/status', [AdminSupportController::class, 'coingoPayoutStatus']);
});
