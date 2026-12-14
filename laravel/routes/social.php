<?php

// social / feed feature routes — owned by the social build.
use App\Http\Controllers\Api\FeedController;
use App\Http\Controllers\Api\SocialController;
use Illuminate\Support\Facades\Route;

Route::prefix('v2/feed')->group(function () {
    // public (viewer resolved from optional bearer token inside the controller)
    Route::get('/', [FeedController::class, 'index']);
    Route::get('/explore', [FeedController::class, 'explore']);
    Route::get('/categories', [FeedController::class, 'categories']);
    Route::get('/user/{userId}', [FeedController::class, 'byUser'])->whereNumber('userId');

    // authed
    Route::middleware('jwt.auth')->group(function () {
        Route::post('/', [FeedController::class, 'store']);
        Route::get('/saved/me', [FeedController::class, 'savedMine']);
        Route::post('/{id}/comments', [FeedController::class, 'addComment'])->whereNumber('id');
        Route::post('/{id}/comments/{commentId}/like', [FeedController::class, 'likeComment'])->whereNumber('id');
        Route::post('/{id}/save', [FeedController::class, 'toggleSave'])->whereNumber('id');
        Route::post('/{id}/like', [FeedController::class, 'toggleLike'])->whereNumber('id');
        Route::post('/{id}/view', [FeedController::class, 'view'])->whereNumber('id');
        Route::post('/{id}/pin', [FeedController::class, 'pin'])->whereNumber('id');
    });

    // public detail routes (after literals)
    Route::get('/{id}', [FeedController::class, 'show'])->whereNumber('id');
    Route::get('/{id}/comments', [FeedController::class, 'comments'])->whereNumber('id');
});

Route::prefix('v2/social')->group(function () {
    Route::get('/reels', [SocialController::class, 'reels']);
    Route::get('/search', [SocialController::class, 'search']);

    Route::middleware('jwt.auth')->group(function () {
        Route::get('/stories', [SocialController::class, 'stories']);
        Route::post('/stories', [SocialController::class, 'createStory']);
        Route::post('/stories/{id}/view', [SocialController::class, 'viewStory'])->whereNumber('id');
        Route::get('/stories/{id}/viewers', [SocialController::class, 'storyViewers'])->whereNumber('id');
        Route::post('/stories/{id}/react', [SocialController::class, 'reactStory'])->whereNumber('id');
        Route::post('/stories/{id}/poll', [SocialController::class, 'voteStoryPoll'])->whereNumber('id');
        Route::post('/stories/{id}/highlight', [SocialController::class, 'highlightStory'])->whereNumber('id');
        Route::get('/highlights/{userId}', [SocialController::class, 'highlights'])->whereNumber('userId');

        Route::post('/reels', [SocialController::class, 'createReel']);
        Route::post('/reels/{id}/view', [SocialController::class, 'viewReel'])->whereNumber('id');

        // player report (admin list/patch live in admin-content routes)
        Route::post('/reports', [SocialController::class, 'createReport']);

        Route::get('/messages/conversations', [SocialController::class, 'conversations']);
        Route::post('/messages/conversations', [SocialController::class, 'startConversation']);
        Route::post('/messages/conversations/{id}/accept', [SocialController::class, 'acceptConversation'])->whereNumber('id');
        Route::get('/messages/{conversationId}', [SocialController::class, 'messages'])->whereNumber('conversationId');
        Route::post('/messages/{conversationId}', [SocialController::class, 'sendMessage'])->whereNumber('conversationId');
        Route::post('/messages/{conversationId}/read', [SocialController::class, 'markRead'])->whereNumber('conversationId');
        Route::post('/messages/{conversationId}/{messageId}/react', [SocialController::class, 'reactMessage'])->whereNumber('conversationId')->whereNumber('messageId');

        Route::get('/messaging-settings', [SocialController::class, 'messagingSettings']);
        Route::put('/messaging-settings', [SocialController::class, 'updateMessagingSettings']);
        Route::get('/profile-social-settings', [SocialController::class, 'profileSocialSettings']);
        Route::put('/profile-social-settings', [SocialController::class, 'updateProfileSocialSettings']);
    });
});
