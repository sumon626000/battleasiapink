<?php

// Foundation (M00): Settings Hub, audit log, unified notification events. Owned by the foundation build.

use App\Http\Controllers\Api\M00\AuditLogController;
use App\Http\Controllers\Api\M00\NotificationPreferenceController;
use App\Http\Controllers\Api\M00\NotificationTemplateController;
use App\Http\Controllers\Api\M00\OutboxController;
use App\Http\Controllers\Api\M00\PublicSettingsController;
use App\Http\Controllers\Api\M00\SettingsHubController;
use Illuminate\Support\Facades\Route;

// ---- public ----
Route::get('v2/settings/public', [PublicSettingsController::class, 'show'])->middleware('throttle:120,1');

// ---- player ----
Route::middleware('jwt.auth')->group(function () {
    Route::get('v2/notification-preferences', [NotificationPreferenceController::class, 'show']);
    Route::put('v2/notification-preferences', [NotificationPreferenceController::class, 'update'])->middleware('throttle:30,1');
});

// ---- admin ----
Route::middleware('jwt.admin')->prefix('v3')->group(function () {
    Route::get('settings-hub', [SettingsHubController::class, 'index']);
    Route::get('settings-hub/{module}', [SettingsHubController::class, 'show'])->where('module', '[a-z][a-z0-9_]*');
    Route::put('settings-hub/{module}', [SettingsHubController::class, 'update'])->where('module', '[a-z][a-z0-9_]*');
    Route::get('settings-hub/{module}/versions', [SettingsHubController::class, 'versions'])->where('module', '[a-z][a-z0-9_]*');
    Route::post('settings-hub/{module}/rollback/{version}', [SettingsHubController::class, 'rollback'])
        ->where(['module' => '[a-z][a-z0-9_]*', 'version' => '[0-9]+']);

    Route::get('audit-logs', [AuditLogController::class, 'index']);
    Route::get('audit-logs/export', [AuditLogController::class, 'export'])->middleware('throttle:10,1');

    $tpl = ['event' => '[a-z0-9_]+(\.[a-z0-9_]+)+', 'channel' => '[a-z_]+', 'locale' => '[a-z]{2}'];
    Route::get('notification-templates', [NotificationTemplateController::class, 'index']);
    Route::get('notification-templates/catalog', [NotificationTemplateController::class, 'catalog']);
    Route::get('notification-templates/{event}/{channel}/{locale}', [NotificationTemplateController::class, 'show'])->where($tpl);
    Route::put('notification-templates/{event}/{channel}/{locale}', [NotificationTemplateController::class, 'update'])->where($tpl);
    Route::get('notification-templates/{event}/{channel}/{locale}/versions', [NotificationTemplateController::class, 'versions'])->where($tpl);
    Route::post('notification-templates/{event}/{channel}/{locale}/rollback/{version}', [NotificationTemplateController::class, 'rollback'])
        ->where($tpl + ['version' => '[0-9]+']);
    Route::post('notification-templates/{event}/{channel}/{locale}/preview', [NotificationTemplateController::class, 'preview'])->where($tpl);
    Route::post('notification-templates/{event}/{channel}/{locale}/test-send', [NotificationTemplateController::class, 'testSend'])
        ->where($tpl)->middleware('throttle:10,1');

    Route::get('notification-outbox', [OutboxController::class, 'index']);
    Route::post('notification-outbox/{id}/resend', [OutboxController::class, 'resend'])->where('id', '[0-9]+');
});
