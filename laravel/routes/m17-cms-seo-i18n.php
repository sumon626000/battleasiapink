<?php

// Module 17 — Global CMS, Search, SEO & Localization (API, prefix /api).
// Web routes (/robots.txt, /sitemap.xml, /__seo/{path}) live in routes/m17-seo-web.php.

use App\Http\Controllers\Api\M17\AdminCmsController as Cms;
use App\Http\Controllers\Api\M17\AdminSeoController as Seo;
use App\Http\Controllers\Api\M17\AdminTranslationsController as Tr;
use App\Http\Controllers\Api\M17\PublicController as Pub;
use Illuminate\Support\Facades\Route;

// ---- public ----
Route::prefix('v2')->group(function () {
    Route::get('/cms/entries', [Pub::class, 'entries']);
    Route::get('/cms/entry/{type}/{key}', [Pub::class, 'entry'])->where(['type' => '[a-z]{2,24}', 'key' => '[a-z0-9-]{1,120}']);
    Route::get('/cms/preview/{token}', [Pub::class, 'preview'])->where('token', '[A-Za-z0-9_\-.]{10,200}');

    Route::get('/i18n/{app}/{locale}', [Pub::class, 'overrides'])->where(['app' => 'player|shop|admin', 'locale' => '[a-z]{2}']);
    Route::middleware('jwt.auth')->group(function () {
        Route::get('/i18n-me', [Pub::class, 'me']);
        Route::put('/i18n-me', [Pub::class, 'updateMe']);
        Route::get('/search/recent', [Pub::class, 'recent']);
        Route::delete('/search/recent', [Pub::class, 'clearRecent']);
    });

    Route::get('/search', [Pub::class, 'search']);
    Route::get('/search/suggest', [Pub::class, 'suggest']);

    Route::get('/seo/meta', [Pub::class, 'meta']);
    Route::get('/seo/tournaments', [Pub::class, 'upcoming']);
});

// ---- admin (jwt.admin + per-action permission inside the controllers) ----
Route::prefix('v3')->middleware('jwt.admin')->group(function () {
    Route::get('/cms/types', [Cms::class, 'types']);
    Route::get('/cms/entries', [Cms::class, 'index']);
    Route::post('/cms/entries', [Cms::class, 'store']);
    Route::get('/cms/entries/{id}', [Cms::class, 'show'])->whereNumber('id');
    Route::put('/cms/entries/{id}', [Cms::class, 'update'])->whereNumber('id');
    Route::delete('/cms/entries/{id}', [Cms::class, 'destroy'])->whereNumber('id');
    Route::get('/cms/entries/{id}/revisions/{version}', [Cms::class, 'revision'])->whereNumber(['id', 'version']);
    Route::post('/cms/entries/{id}/publish', [Cms::class, 'publish'])->whereNumber('id');
    Route::post('/cms/entries/{id}/schedule', [Cms::class, 'schedule'])->whereNumber('id');
    Route::post('/cms/entries/{id}/unschedule', [Cms::class, 'unschedule'])->whereNumber('id');
    Route::post('/cms/entries/{id}/archive', [Cms::class, 'archive'])->whereNumber('id');
    Route::post('/cms/entries/{id}/restore', [Cms::class, 'restore'])->whereNumber('id');
    Route::post('/cms/entries/{id}/rollback/{version}', [Cms::class, 'rollback'])->whereNumber(['id', 'version']);
    Route::post('/cms/entries/{id}/preview', [Cms::class, 'previewLink'])->whereNumber('id');

    Route::get('/seo/pages', [Seo::class, 'pages']);
    Route::post('/seo/pages', [Seo::class, 'storePage']);
    Route::put('/seo/pages/{id}', [Seo::class, 'updatePage'])->whereNumber('id');
    Route::delete('/seo/pages/{id}', [Seo::class, 'deletePage'])->whereNumber('id');
    Route::get('/seo/redirects', [Seo::class, 'redirects']);
    Route::post('/seo/redirects', [Seo::class, 'storeRedirect']);
    Route::put('/seo/redirects/{id}', [Seo::class, 'updateRedirect'])->whereNumber('id');
    Route::delete('/seo/redirects/{id}', [Seo::class, 'deleteRedirect'])->whereNumber('id');
    Route::get('/seo/preview', [Seo::class, 'preview']);
    Route::get('/seo/robots-sitemap', [Seo::class, 'robotsSitemap']);
    Route::post('/seo/flush', [Seo::class, 'flush']);
    Route::get('/search/insights', [Seo::class, 'insights']);

    Route::get('/translations/summary', [Tr::class, 'summary']);
    Route::get('/translations', [Tr::class, 'index']);
    Route::put('/translations/{app}/{locale}', [Tr::class, 'upsert'])->where(['app' => 'player|shop|admin', 'locale' => '[a-z]{2}']);
    Route::post('/translations/{app}/{locale}/import', [Tr::class, 'import'])->where(['app' => 'player|shop|admin', 'locale' => '[a-z]{2}']);
    Route::get('/translations/{app}/{locale}/export', [Tr::class, 'export'])->where(['app' => 'player|shop|admin', 'locale' => '[a-z]{2}']);
});
