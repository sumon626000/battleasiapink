<?php

// File uploads (/api/v1/files/*) and static serving of uploaded files (/api/uploads/*).

use App\Http\Controllers\Api\FileController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1/files')->group(function () {
    // Any signed-in player/admin may upload (same as Node `requireAuth`).
    Route::middleware('jwt.auth')->group(function () {
        Route::post('/upload/{folder}', [FileController::class, 'upload'])->where('folder', '[A-Za-z0-9_-]{1,40}');
        Route::post('/upload/{folder}/multi', [FileController::class, 'uploadMulti'])->where('folder', '[A-Za-z0-9_-]{1,40}');
    });
    Route::delete('/', [FileController::class, 'destroy'])->middleware('jwt.admin');
});

// Static uploads under the /api prefix: GET /api/uploads/<folder>/<file>
Route::get('/uploads/{path}', [FileController::class, 'serve'])->where('path', '.*');
