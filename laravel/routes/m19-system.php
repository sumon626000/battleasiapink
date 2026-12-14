<?php

// Module 19 — System health, backup, maintenance & APK release. Owned by the M19 build.

use App\Http\Controllers\Api\M19\BackupAdminController;
use App\Http\Controllers\Api\M19\HealthAdminController;
use App\Http\Controllers\Api\M19\MaintenanceAdminController;
use App\Http\Controllers\Api\M19\ReleaseAdminController;
use App\Http\Controllers\Api\M19\SystemPublicController;
use Illuminate\Support\Facades\Route;

// ---- public (exempt from the maintenance gate, see config/system_ops.php) ----
Route::get('v2/health', [SystemPublicController::class, 'health'])->middleware('throttle:m19-public');
Route::get('v2/system/status', [SystemPublicController::class, 'status'])->middleware('throttle:m19-public');
Route::get('v2/app/version', [SystemPublicController::class, 'version'])->middleware('throttle:m19-public');
Route::get('v2/app/download/{code?}', [SystemPublicController::class, 'download'])->where('code', '[0-9]+')->middleware('throttle:m19-download');
Route::get('v2/system/backup-files/{id}/{file}', [SystemPublicController::class, 'backupFile'])
    ->where(['id' => '[0-9]+', 'file' => '[A-Za-z0-9._-]+'])->middleware('throttle:m19-download');

// ---- admin ----
Route::middleware(['jwt.admin', 'throttle:m19-admin'])->prefix('v3/system')->group(function () {
    Route::get('health', [HealthAdminController::class, 'show']);
    Route::get('health/summary', [HealthAdminController::class, 'summary']);
    Route::get('health/history', [HealthAdminController::class, 'history']);
    Route::post('health/check', [HealthAdminController::class, 'check']);
    Route::get('alerts', [HealthAdminController::class, 'alerts']);
    Route::post('alerts/{id}/ack', [HealthAdminController::class, 'ack'])->where('id', '[0-9]+');

    Route::get('backups', [BackupAdminController::class, 'index']);
    Route::post('backups', [BackupAdminController::class, 'store'])->middleware('throttle:m19-backup');
    Route::post('backups/{id}/verify', [BackupAdminController::class, 'verify'])->where('id', '[0-9]+');
    Route::post('backups/{id}/link', [BackupAdminController::class, 'link'])->where('id', '[0-9]+');
    Route::post('backups/{id}/pin', [BackupAdminController::class, 'pin'])->where('id', '[0-9]+');
    Route::delete('backups/{id}', [BackupAdminController::class, 'destroy'])->where('id', '[0-9]+');

    Route::get('maintenance', [MaintenanceAdminController::class, 'index']);
    Route::post('maintenance', [MaintenanceAdminController::class, 'store']);
    Route::put('maintenance/{id}', [MaintenanceAdminController::class, 'update'])->where('id', '[0-9]+');
    Route::post('maintenance/{id}/end', [MaintenanceAdminController::class, 'end'])->where('id', '[0-9]+');

    Route::get('releases', [ReleaseAdminController::class, 'index']);
    Route::post('releases/uploads', [ReleaseAdminController::class, 'startUpload']);
    Route::post('releases/uploads/{id}/chunk', [ReleaseAdminController::class, 'chunk'])->withoutMiddleware('throttle:m19-admin')->middleware('throttle:m19-chunk');
    Route::post('releases', [ReleaseAdminController::class, 'store']);
    Route::put('releases/{id}', [ReleaseAdminController::class, 'update'])->where('id', '[0-9]+');
    Route::post('releases/{id}/publish', [ReleaseAdminController::class, 'publish'])->where('id', '[0-9]+');
    Route::post('releases/{id}/withdraw', [ReleaseAdminController::class, 'withdraw'])->where('id', '[0-9]+');
    Route::delete('releases/{id}', [ReleaseAdminController::class, 'destroy'])->where('id', '[0-9]+');
});
