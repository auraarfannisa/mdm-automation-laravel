
<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\MasterOutletPageController;
use App\Http\Controllers\MonitoringController;

Route::get('/login', function () {
    return view('auth.login');
});

Route::get('/', [DashboardController::class, 'index']);

Route::get('/master-outlet-preview', [MasterOutletPageController::class, 'index']);

Route::view('/unggah-data-baru', 'data-management.upload');

Route::view('/koreksi-data-master', 'master-correction.index');

// RIWAYAT & UNDUHAN
Route::view('/unduh-data', 'history.download')
    ->name('history.download');

Route::view('/riwayat-aktivitas', 'history.activity')
    ->name('history.activity');

// MONITORING
Route::prefix('monitoring')->name('monitoring.')->group(function () {
    Route::get('/riwayat-penyimpanan', [MonitoringController::class, 'riwayatPenyimpanan'])
        ->name('riwayat-penyimpanan');

    Route::get('/riwayat-perubahan', [MonitoringController::class, 'riwayatPerubahan'])
        ->name('riwayat-perubahan');

    Route::get('/riwayat-ganti-id', [MonitoringController::class, 'riwayatGantiId'])
        ->name('riwayat-ganti-id');

    Route::get('/riwayat-koreksi-kota', [MonitoringController::class, 'riwayatKoreksiKota'])
        ->name('riwayat-koreksi-kota');
});
