<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\MasterOutletPageController;
use App\Http\Controllers\MonitoringController;
use App\Http\Controllers\UserController;

// HALAMAN LOGIN
Route::middleware('guest')->group(function () {

    // LOGIN UTAMA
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

    // DASHBOARD
    Route::get('/', [DashboardController::class, 'index']);

    // MASTER OUTLET
    Route::get('/master-outlet-preview', [MasterOutletPageController::class, 'index']);

    // DATA MANAGEMENT
    Route::view('/unggah-data-baru', 'data-management.upload');

    Route::view('/koreksi-data-master', 'master-correction.index');

    // MONITORING
    Route::view('/unduh-data', 'history.download')
        ->name('history.download');

    Route::view('/riwayat-aktivitas', 'history.activity')
        ->name('history.activity');

    Route::get('/monitoring/riwayat-penyimpanan', [MonitoringController::class, 'riwayatPenyimpanan'])
        ->name('monitoring.riwayat-penyimpanan');

    // SYSTEM
    Route::view('/pedoman-penggunaan', 'guide.usage')
        ->name('guide.usage');

    // MANAJEMEN PENGGUNA - ADMIN ONLY
    Route::resource('manajemen-pengguna', UserController::class)
        ->middleware('admin')
        ->names('users');

});
