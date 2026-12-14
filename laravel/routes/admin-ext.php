<?php

use App\Http\Controllers\Api\Admin\AdminAppSettingsController;
use App\Http\Controllers\Api\Admin\AdminUsersExtController;
use App\Http\Controllers\Api\Admin\UserController;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

// Alias: the admin frontend addresses the users CRUD under /v3/users/list
// (catalog list, UserEditPage detail/balance/status, ListPage bulk). Reuse UserController.
Route::prefix('v3/users/list')->middleware('jwt.admin')->group(function () {
    Route::get('/', [UserController::class, 'index']);
    Route::patch('/bulk/status', function (Request $r) {
        $ids = array_filter(array_map('intval', (array) $r->input('ids', [])));
        $status = (bool) $r->input('status', false);
        $updated = empty($ids) ? 0 : User::whereIn('id', $ids)->update(['status' => $status]);

        return response()->json(['status' => true, 'data' => ['updated' => $updated]]);
    });
    Route::get('/{id}', [UserController::class, 'show'])->where('id', '[0-9]+');
    Route::put('/{id}', [UserController::class, 'update'])->where('id', '[0-9]+');
    Route::delete('/{id}', [UserController::class, 'destroy'])->where('id', '[0-9]+');
    Route::patch('/{id}/status', [UserController::class, 'setStatus'])->where('id', '[0-9]+');
    Route::patch('/{id}/balance', [UserController::class, 'adjustBalance'])->where('id', '[0-9]+');
});

// Admin user management extras (login history, sessions, referral/transfer/premium settings, role pickers).
Route::prefix('v3/users')->middleware('jwt.admin')->group(function () {
    Route::get('/histories', [AdminUsersExtController::class, 'histories']);

    Route::get('/sessions', [AdminUsersExtController::class, 'sessions']);
    Route::delete('/sessions/all', [AdminUsersExtController::class, 'deleteAllSessions']);
    Route::delete('/sessions/user/{userId}', [AdminUsersExtController::class, 'deleteUserSessions'])->where('userId', '[0-9]+');
    Route::delete('/sessions/{id}', [AdminUsersExtController::class, 'deleteSession'])->where('id', '[0-9]+');

    Route::get('/referral-history', [AdminUsersExtController::class, 'referralHistory']);
    Route::get('/referral-history/stats', [AdminUsersExtController::class, 'referralHistoryStats']);

    Route::get('/referral-settings/details', [AdminUsersExtController::class, 'referralSettingsDetails']);
    Route::put('/referral-settings/update', [AdminUsersExtController::class, 'referralSettingsUpdate']);

    Route::get('/transfer-settings/details', [AdminUsersExtController::class, 'transferSettingsDetails']);
    Route::put('/transfer-settings/update', [AdminUsersExtController::class, 'transferSettingsUpdate']);

    Route::get('/premium/details', [AdminUsersExtController::class, 'premiumDetails']);
    Route::put('/premium/update', [AdminUsersExtController::class, 'premiumUpdate']);

    Route::get('/roles/available-parents', [AdminUsersExtController::class, 'availableParents']);
    Route::get('/roles/available-children', [AdminUsersExtController::class, 'availableChildren']);
});

// Admin app/system settings (mail, oauth, velocity, app-download, site-notice, p1/p2).
Route::prefix('v2/app-settings')->middleware('jwt.admin')->group(function () {
    Route::get('/mail-settings', [AdminAppSettingsController::class, 'mailSettings']);
    Route::put('/mail-settings', [AdminAppSettingsController::class, 'mailUpdate']);
    Route::post('/mail-settings/test', [AdminAppSettingsController::class, 'mailTest']);

    Route::get('/oauth-settings', [AdminAppSettingsController::class, 'oauthSettings']);
    Route::put('/oauth-settings', [AdminAppSettingsController::class, 'oauthUpdate']);

    Route::get('/velocity', [AdminAppSettingsController::class, 'velocity']);
    Route::put('/velocity', [AdminAppSettingsController::class, 'velocityUpdate']);

    Route::put('/app-download', [AdminAppSettingsController::class, 'appDownloadUpdate']);
    Route::post('/app-download/upload', [AdminAppSettingsController::class, 'appDownloadUpload']);

    Route::put('/site-notice', [AdminAppSettingsController::class, 'siteNoticeUpdate']);
    Route::put('/p1', [AdminAppSettingsController::class, 'p1Update']);
    Route::put('/p2', [AdminAppSettingsController::class, 'p2Update']);
});
