
<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\MasterOutletPageController;
use App\Http\Controllers\MonitoringController;
use App\Http\Controllers\UserController;

// HALAMAN LOGIN
Route::middleware('guest')->group(function () {

    // Login utama diarahkan ke login User
    Route::get('/login', function () {
        return redirect()->route('user.login');
    })->name('login');

    // LOGIN ADMIN
    Route::get('/admin/login', function () {
        return view('auth.admin-login');
    })->name('admin.login');

    Route::post('/admin/login', [AuthController::class, 'loginAdmin'])
        ->name('admin.login.process');

    // LOGIN USER
    Route::get('/user/login', function () {
        return view('auth.user-login');
    })->name('user.login');

    Route::post('/user/login', [AuthController::class, 'loginUser'])
        ->name('user.login.process');
});

// HALAMAN APLIKASI
Route::middleware('auth')->group(function () {

    Route::post('/logout', [AuthController::class, 'logout'])
        ->name('logout');

    Route::get('/', [DashboardController::class, 'index']);

    Route::get('/master-outlet-preview', [MasterOutletPageController::class, 'index']);

    Route::view('/unggah-data-baru', 'data-management.upload');

    Route::view('/koreksi-data-master', 'master-correction.index');

    Route::view('/unduh-data', 'history.download')
        ->name('history.download');

    Route::view('/riwayat-aktivitas', 'history.activity')
        ->name('history.activity');

    Route::get('/monitoring/riwayat-penyimpanan', [MonitoringController::class, 'riwayatPenyimpanan'])
        ->name('monitoring.riwayat-penyimpanan');

    // MANAJEMEN PENGGUNA - ADMIN ONLY
    Route::resource('manajemen-pengguna', UserController::class)
        ->middleware('admin')
        ->names('users');
});
