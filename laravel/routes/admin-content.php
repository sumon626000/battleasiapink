<?php

// Admin feed/social moderation + participants history. Owned by the admin-content build.
use App\Http\Controllers\Api\Admin\AdminContentController as C;
use Illuminate\Support\Facades\Route;

Route::middleware('jwt.admin')->group(function () {
    // Feed posts (admin)
    Route::get('v3/feed/list', [C::class, 'feedList']);
    Route::post('v3/feed/list', [C::class, 'feedCreate']);
    Route::patch('v3/feed/list/bulk', [C::class, 'feedBulk']);
    Route::post('v3/feed/list/{id}/view', [C::class, 'feedView'])->whereNumber('id');
    Route::put('v3/feed/list/{id}', [C::class, 'feedUpdate'])->whereNumber('id');
    Route::delete('v3/feed/list/{id}', [C::class, 'feedDelete'])->whereNumber('id');

    // Feed categories
    Route::get('v3/feed/categories', [C::class, 'categories']);
    Route::post('v3/feed/categories', [C::class, 'categoryCreate']);
    Route::put('v3/feed/categories/{id}', [C::class, 'categoryUpdate'])->whereNumber('id');
    Route::delete('v3/feed/categories/{id}', [C::class, 'categoryDelete'])->whereNumber('id');

    // Reels moderation
    Route::get('v2/social/reels/admin', [C::class, 'reelsAdmin']);
    Route::delete('v2/social/reels/{id}', [C::class, 'reelDelete'])->whereNumber('id');

    // Social reports
    Route::get('v2/social/reports', [C::class, 'reports']);
    Route::patch('v2/social/reports/{id}', [C::class, 'reportUpdate'])->whereNumber('id');

    // Participants history
    Route::get('v3/games/participants-history', [C::class, 'participantsHistory']);
});
