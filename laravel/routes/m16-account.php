<?php

// Module 16 — Advanced user account, security dashboard, sessions, data rights (player v2 + admin v3).

use App\Http\Controllers\Api\M16\AccountController;
use App\Http\Controllers\Api\M16\AdminAccountSecurityController;
use App\Http\Controllers\Api\M16\DataRightsController;
use App\Http\Controllers\Api\M16\SecurityController;
use App\Http\Controllers\Api\M16\SessionController;
use App\Http\Controllers\Api\M16\TwoFactorLoginController;
use App\Support\Jwt;
use App\Support\Settings;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;

// Throttle runs before jwt.auth (middleware priority), so derive the user from the bearer token itself.
$m16Key = function (Request $r): string {
    $h = (string) $r->header('Authorization', '');
    $t = str_starts_with($h, 'Bearer ') ? substr($h, 7) : ($h ?: (string) $r->cookie(config('battleasia.cookie.access'), ''));
    $p = $t !== '' ? Jwt::verify($t) : null;

    return ! empty($p['userId']) ? 'u:'.$p['userId'] : 'ip:'.$r->ip();
};
RateLimiter::for('m16-sensitive', fn (Request $r) => Limit::perMinute(max(1, (int) Settings::get('account_security.sensitive_per_minute', 20)))->by($m16Key($r)));
RateLimiter::for('m16-read', fn (Request $r) => Limit::perMinute(120)->by($m16Key($r)));
RateLimiter::for('m16-2fa-login', fn (Request $r) => Limit::perMinute(10)->by('ip:'.$r->ip()));

// Public
Route::post('v2/users/signin/2fa', [TwoFactorLoginController::class, 'verify'])->middleware('throttle:m16-2fa-login');
Route::get('v2/account/locations', [AccountController::class, 'locations'])->middleware('throttle:120,1');

// Player (owner-scoped)
Route::prefix('v2/account')->middleware('jwt.auth')->group(function () {
    Route::middleware('throttle:m16-read')->group(function () {
        Route::get('/overview', [AccountController::class, 'overview']);
        Route::get('/security', [SecurityController::class, 'show']);
        Route::get('/recovery-codes', [SecurityController::class, 'recoveryStatus']);
        Route::get('/sessions', [SessionController::class, 'index']);
        Route::get('/login-history', [SessionController::class, 'history']);
        Route::get('/security-events', [SessionController::class, 'events']);
        Route::get('/data', [DataRightsController::class, 'show']);
        Route::get('/data/exports/{id}/download', [DataRightsController::class, 'download']);
        Route::put('/profile', [AccountController::class, 'updateProfile']);
        Route::put('/privacy', [AccountController::class, 'updatePrivacy']);
        Route::put('/preferences', [AccountController::class, 'updatePreferences']);
        Route::post('/devices/reviewed', [AccountController::class, 'devicesReviewed']);
    });

    Route::middleware('throttle:m16-sensitive')->group(function () {
        Route::put('/username', [AccountController::class, 'updateUsername']);
        Route::post('/password', [AccountController::class, 'changePassword']);
        Route::post('/lock', [AccountController::class, 'lock']);
        Route::post('/security/step-up', [SecurityController::class, 'stepUp']);
        Route::post('/2fa/setup', [SecurityController::class, 'twoFactorSetup']);
        Route::post('/2fa/confirm', [SecurityController::class, 'twoFactorConfirm']);
        Route::post('/2fa/disable', [SecurityController::class, 'twoFactorDisable']);
        Route::post('/recovery-codes/regenerate', [SecurityController::class, 'recoveryRegenerate']);
        Route::post('/wallet-pin', [SecurityController::class, 'pinSet']);
        Route::delete('/wallet-pin', [SecurityController::class, 'pinRemove']);
        Route::post('/phone/send', [SecurityController::class, 'phoneSend']);
        Route::post('/phone/verify', [SecurityController::class, 'phoneVerify']);
        Route::post('/email/change', [SecurityController::class, 'emailChange']);
        Route::post('/email/verify', [SecurityController::class, 'emailVerify']);
        Route::delete('/sessions/{id}', [SessionController::class, 'revoke']);
        Route::post('/sessions/end-others', [SessionController::class, 'endOthers']);
        Route::post('/sessions/logout-all', [SessionController::class, 'logoutAll']);
        Route::post('/sessions/{id}/trust', [SessionController::class, 'trust']);
        Route::delete('/sessions/{id}/trust', [SessionController::class, 'trust']);
        Route::post('/sessions/{id}/report', [SessionController::class, 'report']);
        Route::post('/data/export', [DataRightsController::class, 'requestExport']);
        Route::post('/data/deletion', [DataRightsController::class, 'requestDeletion']);
        Route::delete('/data/deletion', [DataRightsController::class, 'cancelDeletion']);
    });
});

// Admin (permission-checked in the controller: account-security.view|manage, account-data.manage)
Route::prefix('v3/account-security')->middleware(['jwt.admin', 'throttle:120,1'])->group(function () {
    Route::get('/users/{id}', [AdminAccountSecurityController::class, 'summary'])->where('id', '[0-9]+');
    Route::get('/users/{id}/sessions', [AdminAccountSecurityController::class, 'sessions'])->where('id', '[0-9]+');
    Route::post('/users/{id}/sessions/revoke-all', [AdminAccountSecurityController::class, 'revokeAll'])->where('id', '[0-9]+');
    Route::post('/users/{id}/sessions/{sessionId}/revoke', [AdminAccountSecurityController::class, 'revoke'])->where(['id' => '[0-9]+', 'sessionId' => '[0-9]+']);
    Route::get('/users/{id}/login-history', [AdminAccountSecurityController::class, 'loginHistory'])->where('id', '[0-9]+');
    Route::get('/users/{id}/events', [AdminAccountSecurityController::class, 'events'])->where('id', '[0-9]+');
    Route::post('/users/{id}/lock', [AdminAccountSecurityController::class, 'lock'])->where('id', '[0-9]+');
    Route::post('/users/{id}/unlock', [AdminAccountSecurityController::class, 'unlock'])->where('id', '[0-9]+');
    Route::post('/users/{id}/reset-2fa', [AdminAccountSecurityController::class, 'reset2fa'])->where('id', '[0-9]+');
    Route::post('/users/{id}/reset-wallet-pin', [AdminAccountSecurityController::class, 'resetPin'])->where('id', '[0-9]+');
    Route::get('/deletion-requests', [AdminAccountSecurityController::class, 'deletionRequests']);
    Route::post('/deletion-requests/{id}/approve', [AdminAccountSecurityController::class, 'approveDeletion'])->where('id', '[0-9]+');
    Route::post('/deletion-requests/{id}/reject', [AdminAccountSecurityController::class, 'rejectDeletion'])->where('id', '[0-9]+');
    Route::get('/locations', [AdminAccountSecurityController::class, 'locations']);
    Route::post('/locations', [AdminAccountSecurityController::class, 'storeLocation']);
    Route::put('/locations/{id}', [AdminAccountSecurityController::class, 'updateLocation'])->where('id', '[0-9]+');
    Route::delete('/locations/{id}', [AdminAccountSecurityController::class, 'deleteLocation'])->where('id', '[0-9]+');
});
