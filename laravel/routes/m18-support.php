<?php

// Module 18 — Advanced Support & Dispute Management (+ Module 07 Help center).
// Rate limits are per user inside the controllers. Live chat (/v2/customer-support/*) is unchanged and still used by the APK;
// a chat can be wrapped as a ticket (messages mirror both ways).

use App\Http\Controllers\Api\M18\AdminSupportDeskController as Desk;
use App\Http\Controllers\Api\M18\HelpCenterController as Help;
use App\Http\Controllers\Api\M18\SupportDeskController as Support;
use Illuminate\Support\Facades\Route;

// ---- public: help center + support config + signed evidence files ----
Route::prefix('v2/help')->group(function () {
    Route::get('/categories', [Help::class, 'categories']);
    Route::get('/articles', [Help::class, 'articles']);
    Route::get('/articles/{slug}', [Help::class, 'article'])->where('slug', '[a-z0-9-]{1,120}');
    Route::post('/articles/{slug}/feedback', [Help::class, 'feedback'])->where('slug', '[a-z0-9-]{1,120}');
});

Route::prefix('v2/support')->group(function () {
    Route::get('/config', [Support::class, 'config']);
    Route::get('/files/{id}', [Support::class, 'file'])->whereNumber('id'); // HMAC-signed, viewer-bound, short-lived

    Route::middleware('jwt.auth')->group(function () {
        Route::get('/summary', [Support::class, 'summary']);
        Route::get('/tickets', [Support::class, 'tickets']);
        Route::post('/tickets', [Support::class, 'createTicket']);
        Route::get('/tickets/{id}', [Support::class, 'ticket'])->whereNumber('id');
        Route::post('/tickets/{id}/messages', [Support::class, 'reply'])->whereNumber('id');
        Route::post('/tickets/{id}/reopen', [Support::class, 'reopen'])->whereNumber('id');
        Route::post('/tickets/{id}/rate', [Support::class, 'rate'])->whereNumber('id');
        Route::post('/tickets/{id}/close', [Support::class, 'close'])->whereNumber('id');
        Route::post('/attachments', [Support::class, 'upload']);
        Route::get('/linkables', [Support::class, 'linkables']);
        Route::get('/linkables/resolve', [Support::class, 'resolveLinkable']);
        Route::get('/disputes', [Support::class, 'disputes']);
        Route::post('/disputes', [Support::class, 'openDispute']);
        Route::get('/disputes/{id}', [Support::class, 'dispute'])->whereNumber('id');
        Route::post('/disputes/{id}/evidence', [Support::class, 'evidence'])->whereNumber('id');
        Route::post('/disputes/{id}/appeal', [Support::class, 'appeal'])->whereNumber('id');
    });
});

// ---- staff workspace ----
Route::prefix('v3/support')->middleware('jwt.admin')->group(function () {
    Route::get('/tickets', [Desk::class, 'tickets']);
    Route::post('/tickets', [Desk::class, 'createForUser']);
    Route::post('/tickets/bulk', [Desk::class, 'bulk']);
    Route::get('/tickets/{id}', [Desk::class, 'ticket'])->whereNumber('id');
    Route::post('/tickets/{id}/messages', [Desk::class, 'reply'])->whereNumber('id');
    Route::post('/tickets/{id}/status', [Desk::class, 'status'])->whereNumber('id');
    Route::post('/tickets/{id}/assign', [Desk::class, 'assign'])->whereNumber('id');
    Route::post('/tickets/{id}/priority', [Desk::class, 'priority'])->whereNumber('id');
    Route::put('/tickets/{id}/tags', [Desk::class, 'tags'])->whereNumber('id');
    Route::post('/tickets/{id}/escalate', [Desk::class, 'escalate'])->whereNumber('id');
    Route::post('/tickets/{id}/merge', [Desk::class, 'merge'])->whereNumber('id');
    Route::post('/tickets/{id}/legal-hold', [Desk::class, 'legalHold'])->whereNumber('id');
    Route::post('/tickets/{id}/dispute', [Desk::class, 'toDispute'])->whereNumber('id');
    Route::post('/conversations/{id}/convert', [Desk::class, 'convertChat'])->whereNumber('id');
    Route::get('/conversations/{id}/ticket', [Desk::class, 'chatTicket'])->whereNumber('id');
    Route::get('/staff', [Desk::class, 'staffList']);
    Route::get('/workload', [Desk::class, 'workload']);
    Route::get('/canned', [Desk::class, 'canned']);
    Route::post('/canned', [Desk::class, 'saveCanned']);
    Route::put('/canned/{id}', [Desk::class, 'saveCanned'])->whereNumber('id');
    Route::delete('/canned/{id}', [Desk::class, 'deleteCanned'])->whereNumber('id');
    Route::post('/attachments/{id}/link', [Desk::class, 'attachmentLink'])->whereNumber('id');
    Route::get('/disputes', [Desk::class, 'disputes']);
    Route::get('/disputes/{id}', [Desk::class, 'dispute'])->whereNumber('id');
    Route::post('/disputes/{id}/assign', [Desk::class, 'disputeAssign'])->whereNumber('id');
    Route::post('/disputes/{id}/status', [Desk::class, 'disputeStatus'])->whereNumber('id');
    Route::post('/disputes/{id}/notes', [Desk::class, 'disputeNote'])->whereNumber('id');
    Route::post('/disputes/{id}/decision', [Desk::class, 'decide'])->whereNumber('id');
    Route::post('/disputes/{id}/appeal-decision', [Desk::class, 'appealDecision'])->whereNumber('id');
    Route::post('/disputes/{id}/outcomes/{outcomeId}/execute', [Desk::class, 'execute'])->whereNumber('id')->whereNumber('outcomeId');
    Route::post('/disputes/{id}/outcomes/{outcomeId}/cancel', [Desk::class, 'cancelOutcome'])->whereNumber('id')->whereNumber('outcomeId');
    Route::post('/disputes/{id}/legal-hold', [Desk::class, 'disputeLegalHold'])->whereNumber('id');
    // help center CMS
    Route::get('/help', [Help::class, 'adminIndex']);
    Route::post('/help/categories', [Help::class, 'saveCategory']);
    Route::put('/help/categories/{id}', [Help::class, 'saveCategory'])->whereNumber('id');
    Route::delete('/help/categories/{id}', [Help::class, 'deleteCategory'])->whereNumber('id');
    Route::post('/help/articles', [Help::class, 'saveArticle']);
    Route::put('/help/articles/{id}', [Help::class, 'saveArticle'])->whereNumber('id');
    Route::delete('/help/articles/{id}', [Help::class, 'deleteArticle'])->whereNumber('id');
});
