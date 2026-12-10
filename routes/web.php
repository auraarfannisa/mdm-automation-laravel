
<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\MasterOutletPageController;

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
