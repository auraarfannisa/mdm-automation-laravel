
<?php

use Illuminate\Support\Facades\Route;

use App\Http\Controllers\Api\ImportController;
use App\Http\Controllers\Api\MatchingController;
use App\Http\Controllers\Api\DraftController;
use App\Http\Controllers\Api\MasterOutletController;
use App\Http\Controllers\Api\HistoryController;
use App\Http\Controllers\Api\ExportController;
use App\Http\Controllers\Api\ReferenceController;

// IMPORT & CLEANSING
Route::prefix('import')->group(function () {
    Route::post('/upload', [ImportController::class, 'upload']);
    Route::post('/preview', [ImportController::class, 'preview']);
    Route::post('/cleanse', [ImportController::class, 'cleanse']);

    // Daftar kota resmi dari master wilayah
    Route::get('/wilayah', [ImportController::class, 'wilayah']);

    Route::get('/{token}/result', [ImportController::class, 'result']);
    Route::get('/{token}/anomalies', [ImportController::class, 'anomalies']);
    Route::put('/{token}/edit', [ImportController::class, 'edit']);
});

// MATCHING & REVIEW
Route::prefix('matching')->group(function () {
    Route::post('/{token}/process', [MatchingController::class, 'process']);
    Route::get('/{token}/result', [MatchingController::class, 'result']);
    Route::put('/{token}/review', [MatchingController::class, 'review']);
    Route::post('/{token}/commit', [MatchingController::class, 'commit']);
    Route::get('/{token}/export', [MatchingController::class, 'exportResult']);
});

// DRAFT
Route::prefix('drafts')->group(function () {
    Route::get('/latest', [DraftController::class, 'latest']);
    Route::get('/{token}', [DraftController::class, 'show']);
    Route::delete('/{token}', [DraftController::class, 'destroy']);
});

// MASTER OUTLET
Route::prefix('master-outlets')->group(function () {
    Route::get('/', [MasterOutletController::class, 'index']);
    Route::get('/search', [MasterOutletController::class, 'search']);
    Route::post('/corrections/preview', [MasterOutletController::class, 'previewCorrection']);
    Route::post('/corrections', [MasterOutletController::class, 'saveCorrection']);
    Route::get('/{id}', [MasterOutletController::class, 'show']);
});

// HISTORY
Route::prefix('history')->group(function () {
    Route::get('/batches', [HistoryController::class, 'batches']);
    Route::get('/batches/{id}', [HistoryController::class, 'batch']);
    Route::get('/logs', [HistoryController::class, 'logs']);
    Route::get('/ids', [HistoryController::class, 'ids']);
    Route::get('/city-corrections', [HistoryController::class, 'cityCorrections']);
    Route::get('/download-batches', [HistoryController::class, 'downloadBatches']);
});

// EXPORT
// Unduh seluruh data master outlet
Route::get('/export/master-outlets', [ExportController::class, 'masterOutlets']);
Route::get('/export/new-outlets/{batchId}', [ExportController::class, 'newOutlets'])->whereNumber('batchId');

// Riwayat hasil cleansing yang sudah berhasil disimpan ke master
Route::get('/export/cleansing/history', [
    ExportController::class,
    'cleansingHistory'
]);

// Unduh arsip hasil cleansing berdasarkan ID
Route::get('/export/cleansing/{id}/download', [
    ExportController::class,
    'downloadCleansing'
])->whereNumber('id');

// REFERENCES
Route::prefix('references')->group(function () {
    Route::get('/regions', [ReferenceController::class, 'regions']);
    Route::get('/segments', [ReferenceController::class, 'segments']);
});
