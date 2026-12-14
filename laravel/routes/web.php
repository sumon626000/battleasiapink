<?php

use App\Http\Controllers\Api\FileController;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Support\Facades\Route;
use Illuminate\View\Middleware\ShareErrorsFromSession;

Route::get('/', function () {
    return view('welcome');
});

// Uploaded files without the /api prefix (production .htaccess/nginx rewrite /uploads/* here too).
// Stateless: skip the session/CSRF/cookie stack so a static file never sets a cookie.
Route::get('/uploads/{path}', [FileController::class, 'serve'])
    ->where('path', '.*')
    ->withoutMiddleware([
        EncryptCookies::class,
        AddQueuedCookiesToResponse::class,
        StartSession::class,
        ShareErrorsFromSession::class,
        ValidateCsrfToken::class,
        PreventRequestForgery::class,
    ]);

// Module 17 — robots.txt, sitemap.xml, crawler prerender
require __DIR__.'/m17-seo-web.php';
