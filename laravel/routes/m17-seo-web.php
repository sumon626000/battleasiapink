<?php

// Module 17 — crawler-facing web routes (no /api prefix, stateless: no session/cookies/CSRF).
// Production: docroot .htaccess sends /robots.txt, /sitemap.xml and crawler requests for SPA routes here
// via seo-entry.php (deploy/hostinger-m17/). See progress/M17-cms-seo-i18n.md.

use App\Http\Controllers\Api\M17\SeoWebController;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Support\Facades\Route;
use Illuminate\View\Middleware\ShareErrorsFromSession;

$stateless = [EncryptCookies::class, AddQueuedCookiesToResponse::class, StartSession::class, ShareErrorsFromSession::class, ValidateCsrfToken::class, PreventRequestForgery::class];

Route::get('/robots.txt', [SeoWebController::class, 'robots'])->withoutMiddleware($stateless);
Route::get('/sitemap.xml', [SeoWebController::class, 'sitemap'])->withoutMiddleware($stateless);
Route::get('/__seo/{path?}', [SeoWebController::class, 'render'])->where('path', '.*')->withoutMiddleware($stateless);
