<?php

// Admin integrity routes (KYC, fraud holds, disputes, match reports, ledger, audit).
use App\Http\Controllers\Api\Admin\IntegrityController;
use Illuminate\Support\Facades\Route;

Route::prefix('v3/integrity')->middleware('jwt.admin')->group(function () {
    Route::get('/ops', [IntegrityController::class, 'ops']);
    Route::get('/ledger', [IntegrityController::class, 'ledger']);
    Route::get('/kyc', [IntegrityController::class, 'kyc']);
    Route::get('/fraud-holds', [IntegrityController::class, 'fraudHolds']);
    Route::get('/disputes', [IntegrityController::class, 'disputes']);
    Route::get('/match-reports', [IntegrityController::class, 'matchReports']);
    Route::get('/fingerprints', [IntegrityController::class, 'fingerprints']);
    Route::get('/ocr', [IntegrityController::class, 'ocr']);
    Route::get('/audit', [IntegrityController::class, 'audit']);

    Route::patch('/kyc/{id}', [IntegrityController::class, 'patchKyc'])->whereNumber('id');
    Route::patch('/fraud-holds/{id}', [IntegrityController::class, 'patchFraudHold'])->whereNumber('id');
    Route::patch('/match-reports/{id}', [IntegrityController::class, 'patchMatchReport'])->whereNumber('id');
    Route::patch('/disputes/{id}', [IntegrityController::class, 'patchDispute'])->whereNumber('id');
    Route::patch('/ocr/{id}', [IntegrityController::class, 'patchOcr'])->whereNumber('id');

    Route::put('/reserve', [IntegrityController::class, 'putReserve']);
    Route::put('/high-value', [IntegrityController::class, 'putHighValue']);
});
