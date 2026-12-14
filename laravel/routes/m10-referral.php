<?php

// Module 10 — Advanced Referral & Ambassador System (+ 10.1 Referral Management Center). Owned by the M10 build.

use App\Http\Controllers\Api\M10\ReferralAdminController as A;
use App\Http\Controllers\Api\M10\ReferralController as P;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;

// Named limiters keyed by the signed-in user (falls back to IP) and the route, so one player's traffic never
// throttles another on a shared network. m10-<n> = n requests per minute.
foreach ([5, 10, 30, 60, 120] as $n) {
    RateLimiter::for("m10-{$n}", function (Request $r) use ($n) {
        $u = $r->attributes->get('authUser');

        return Limit::perMinute($n)->by(($u ? 'u'.$u->id : 'ip'.$r->ip()).'|'.($r->route()?->uri() ?? ''));
    });
}

// ---- public ----
Route::prefix('v2/referral')->group(function () {
    Route::get('config', [P::class, 'config'])->middleware('throttle:m10-120');
    Route::get('resolve/{code}', [P::class, 'resolve'])->middleware('throttle:m10-60')->where('code', '[A-Za-z0-9_.\-]{1,60}');
    Route::post('click', [P::class, 'click'])->middleware('throttle:m10-30');
});

// ---- player ----
Route::prefix('v2/referral')->middleware('jwt.auth')->group(function () {
    Route::get('me', [P::class, 'me'])->middleware('throttle:m10-120');
    Route::get('invites', [P::class, 'invites'])->middleware('throttle:m10-120');
    Route::get('invites/{id}', [P::class, 'invite'])->whereNumber('id')->middleware('throttle:m10-120');
    Route::get('rewards', [P::class, 'rewards'])->middleware('throttle:m10-120');
    Route::post('rewards/{id}/claim', [P::class, 'claimReward'])->whereNumber('id')->middleware('throttle:m10-30');
    Route::post('milestones/{key}/claim', [P::class, 'claimMilestone'])->middleware('throttle:m10-30');
    Route::get('leaderboard', [P::class, 'leaderboard'])->middleware('throttle:m10-60');
    Route::post('apply-code', [P::class, 'applyCode'])->middleware('throttle:m10-10');
    Route::post('custom-code', [P::class, 'requestCustomCode'])->middleware('throttle:m10-10');
    Route::get('ambassador', [P::class, 'ambassador'])->middleware('throttle:m10-60');
    Route::post('ambassador/apply', [P::class, 'ambassadorApply'])->middleware('throttle:m10-5');
    Route::get('appeals', [P::class, 'appeals'])->middleware('throttle:m10-60');
    Route::post('appeals', [P::class, 'appeal'])->middleware('throttle:m10-5');
});

// ---- admin: Referral Management Center ----
Route::prefix('v3/referral')->middleware('jwt.admin')->group(function () {
    Route::get('overview', [A::class, 'overview']);
    Route::get('config', [A::class, 'config']);
    Route::put('config', [A::class, 'updateConfig'])->middleware('throttle:m10-30');
    Route::post('notification-preview', [A::class, 'previewNotification']);
    Route::get('leaderboard', [A::class, 'leaderboard']);

    Route::get('events', [A::class, 'events']);
    Route::get('events/{id}', [A::class, 'event'])->whereNumber('id');
    Route::post('events/{id}/{action}', [A::class, 'decideEvent'])->whereNumber('id')->middleware('throttle:m10-60');

    Route::get('rewards', [A::class, 'rewards']);
    Route::post('rewards/{id}/{action}', [A::class, 'decideReward'])->whereNumber('id')->middleware('throttle:m10-60');

    Route::get('risk-flags', [A::class, 'flags']);
    Route::post('risk-flags/{id}/{action}', [A::class, 'resolveFlag'])->whereNumber('id');

    Route::get('campaigns', [A::class, 'campaigns']);
    Route::post('campaigns', [A::class, 'createCampaign']);
    Route::put('campaigns/{id}', [A::class, 'updateCampaign'])->whereNumber('id');
    Route::post('campaigns/{id}/status', [A::class, 'campaignStatus'])->whereNumber('id');

    Route::get('changes', [A::class, 'changes']);
    Route::post('changes/{id}/{action}', [A::class, 'decideChange'])->whereNumber('id');

    Route::get('applications', [A::class, 'applications']);
    Route::post('applications/{id}/{action}', [A::class, 'decideApplication'])->whereNumber('id');
    Route::get('ambassadors', [A::class, 'ambassadors']);
    Route::put('ambassadors/{id}', [A::class, 'updateAmbassador'])->whereNumber('id');

    Route::get('codes', [A::class, 'codes']);
    Route::post('codes/{id}/{action}', [A::class, 'decideCode'])->whereNumber('id');

    Route::get('appeals', [A::class, 'appeals']);
    Route::post('appeals/{id}/resolve', [A::class, 'resolveAppeal'])->whereNumber('id');

    Route::get('export/{kind}', [A::class, 'export']);
});
