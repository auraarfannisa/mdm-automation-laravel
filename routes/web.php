
<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\DashboardController;

Route::get('/login', function () {
    return view('auth.login');
});

Route::get('/', [DashboardController::class, 'index']);
Route::view('/master-outlet-preview', 'master-outlet.index');