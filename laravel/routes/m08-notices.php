<?php

// Module 08 — Advanced User Notice System (banner / modal / notice center). Owned by the M08 build.

use App\Http\Controllers\Api\M08\AdminNoticeController;
use App\Http\Controllers\Api\M08\NoticeController;
use Illuminate\Support\Facades\Route;

// ---- public (optional auth: guests get "all" audience banners/modals with local-only state) ----
Route::get('v2/notices/active', [NoticeController::class, 'active'])->middleware('throttle:240,1');

// ---- player ----
Route::middleware('jwt.auth')->prefix('v2/notices')->group(function () {
    Route::get('inbox', [NoticeController::class, 'inbox']);
    Route::get('unread-count', [NoticeController::class, 'unreadCount']);
    Route::post('read-all', [NoticeController::class, 'readAll'])->middleware('throttle:30,1');
    Route::post('{id}/seen', [NoticeController::class, 'seen'])->where('id', '[0-9]+')->middleware('throttle:120,1');
    Route::post('{id}/read', [NoticeController::class, 'read'])->where('id', '[0-9]+')->middleware('throttle:120,1');
    Route::post('{id}/dismiss', [NoticeController::class, 'dismiss'])->where('id', '[0-9]+')->middleware('throttle:120,1');
});

// ---- admin ----
Route::middleware('jwt.admin')->prefix('v3/notices')->group(function () {
    Route::get('/', [AdminNoticeController::class, 'index']);
    Route::post('/', [AdminNoticeController::class, 'store']);
    Route::get('meta', [AdminNoticeController::class, 'meta']);
    Route::post('preview', [AdminNoticeController::class, 'preview']);
    Route::get('{id}', [AdminNoticeController::class, 'show'])->where('id', '[0-9]+');
    Route::put('{id}', [AdminNoticeController::class, 'update'])->where('id', '[0-9]+');
    Route::delete('{id}', [AdminNoticeController::class, 'destroy'])->where('id', '[0-9]+');
    Route::post('{id}/activate', [AdminNoticeController::class, 'activate'])->where('id', '[0-9]+');
    Route::post('{id}/deactivate', [AdminNoticeController::class, 'deactivate'])->where('id', '[0-9]+');
    Route::post('{id}/duplicate', [AdminNoticeController::class, 'duplicate'])->where('id', '[0-9]+');
    Route::get('{id}/log', [AdminNoticeController::class, 'log'])->where('id', '[0-9]+');
    Route::get('{id}/stats', [AdminNoticeController::class, 'stats'])->where('id', '[0-9]+');
});
