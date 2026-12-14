<?php

// W4 — admin / staff account security: admin 2FA sign-in step, own security (2FA + sessions), staff sessions & 2FA reset.
// The admin sign-in / refresh / logout themselves stay in routes/admin.php (Admin\AuthController, extended in W4).

use App\Http\Controllers\Api\M16\AdminSelfSecurityController;
use App\Http\Controllers\Api\M16\AdminTwoFactorLoginController;
use App\Http\Controllers\Api\M16\StaffSecurityController;
use App\Support\Jwt;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;

// Throttle runs before jwt.admin, so derive the user from the bearer token / admin cookie itself.
$w4Key = function (Request $r): string {
    $t = (string) ($r->bearerToken() ?? $r->cookie(config('battleasia.cookie.admin_access'), ''));
    $p = $t !== '' ? Jwt::verify($t) : null;

    return ! empty($p['userId']) ? 'u:'.$p['userId'] : 'ip:'.$r->ip();
};
RateLimiter::for('w4-admin-2fa-login', fn (Request $r) => Limit::perMinute(10)->by('ip:'.$r->ip()));
RateLimiter::for('w4-admin-sensitive', fn (Request $r) => Limit::perMinute(10)->by($w4Key($r)));
RateLimiter::for('w4-admin-read', fn (Request $r) => Limit::perMinute(120)->by($w4Key($r)));

// Public: second step of the admin sign-in.
Route::post('v3/users/auth/signin/2fa', [AdminTwoFactorLoginController::class, 'verify'])->middleware('throttle:w4-admin-2fa-login');

Route::prefix('v3/admin-security')->middleware('jwt.admin')->group(function () {
    // Own account ("My account → Security")
    Route::get('/me', [AdminSelfSecurityController::class, 'show'])->middleware('throttle:w4-admin-read');
    Route::get('/me/sessions', [AdminSelfSecurityController::class, 'sessions'])->middleware('throttle:w4-admin-read');
    Route::middleware('throttle:w4-admin-sensitive')->group(function () {
        Route::post('/me/2fa/setup', [AdminSelfSecurityController::class, 'setup']);
        Route::post('/me/2fa/confirm', [AdminSelfSecurityController::class, 'confirm']);
        Route::post('/me/2fa/disable', [AdminSelfSecurityController::class, 'disable']);
        Route::post('/me/recovery-codes/regenerate', [AdminSelfSecurityController::class, 'regenerate']);
        Route::delete('/me/sessions/{id}', [AdminSelfSecurityController::class, 'revoke'])->where('id', '[0-9]+');
        Route::post('/me/sessions/end-others', [AdminSelfSecurityController::class, 'endOthers']);
    });

    // Staff (permission-checked in the controller)
    Route::get('/staff', [StaffSecurityController::class, 'index'])->middleware('throttle:w4-admin-read');
    Route::get('/staff/{id}/sessions', [StaffSecurityController::class, 'sessions'])->middleware('throttle:w4-admin-read')->where('id', '[0-9]+');
    Route::middleware('throttle:w4-admin-sensitive')->group(function () {
        Route::post('/staff/{id}/sessions/{sessionId}/revoke', [StaffSecurityController::class, 'revoke'])->where(['id' => '[0-9]+', 'sessionId' => '[0-9]+']);
        Route::post('/staff/{id}/sessions/revoke-all', [StaffSecurityController::class, 'revokeAll'])->where('id', '[0-9]+');
        Route::post('/staff/{id}/lockout/clear', [StaffSecurityController::class, 'clearLockout'])->where('id', '[0-9]+');
        Route::post('/staff/{id}/2fa/reset', [StaffSecurityController::class, 'resetTwoFactor'])->where('id', '[0-9]+');
    });
});
