<?php

use App\Http\Controllers\Api\AuthController;
use Illuminate\Support\Facades\Route;

Route::prefix('v2/users')->group(function () {
    // public auth
    Route::get('/check-email', [AuthController::class, 'checkEmail']);
    Route::post('/signup', [AuthController::class, 'signup']);
    Route::post('/signin', [AuthController::class, 'signin']);
    Route::post('/logout', [AuthController::class, 'logout']);
    Route::post('/refresh', [AuthController::class, 'refresh']);
    Route::post('/verify-email-signup', [AuthController::class, 'verifyEmailSignup']);
    Route::post('/resend-verification-code', [AuthController::class, 'resendVerification']);
    Route::post('/forgot-password', [AuthController::class, 'forgotPassword']);
    Route::post('/verify-reset-code', [AuthController::class, 'verifyResetCode']);
    Route::post('/reset-password', [AuthController::class, 'resetPassword']);

    // authenticated
    Route::middleware('jwt.auth')->group(function () {
        Route::get('/me', [AuthController::class, 'me']);
        Route::post('/verify-password', [AuthController::class, 'verifyPassword']);
    });
});

// Feature route groups (each owned by its own file to keep changes isolated).
require __DIR__.'/profile.php';
require __DIR__.'/games.php';
require __DIR__.'/wallet.php';
require __DIR__.'/shop.php';
require __DIR__.'/misc.php';
require __DIR__.'/social.php';
require __DIR__.'/admin.php';
require __DIR__.'/integrity.php';
require __DIR__.'/engagement.php';
require __DIR__.'/admin-engagement.php';
require __DIR__.'/admin-support2.php';
require __DIR__.'/admin-content.php';
require __DIR__.'/admin-ext.php';
require __DIR__.'/files.php';
require __DIR__.'/m00-foundation.php';
require __DIR__.'/m15-motion.php';
require __DIR__.'/m02-themes.php';
require __DIR__.'/m04-xp.php';
require __DIR__.'/m08-notices.php';
require __DIR__.'/m01-tournament.php';
require __DIR__.'/m16-account.php';
require __DIR__.'/m03-missions.php';
require __DIR__.'/m12-covers.php';
require __DIR__.'/m07-lfg.php';
require __DIR__.'/m18-support.php';
require __DIR__.'/m10-referral.php';
require __DIR__.'/m06-wallet.php';
require __DIR__.'/m20-command-center.php';
require __DIR__.'/m11-marketplace.php';
require __DIR__.'/m13-performance.php';
require __DIR__.'/m19-system.php';
require __DIR__.'/m17-cms-seo-i18n.php';
require __DIR__.'/m16-admin-security.php'; // W4 admin 2FA + staff sessions
