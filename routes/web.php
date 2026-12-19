<?php

use App\Http\Controllers\v1\Auth\PasswordResetController;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Web Routes
|--------------------------------------------------------------------------
|
| Here is where you can register web routes for your application. These
| routes are loaded by the RouteServiceProvider and all of them will
| be assigned to the "web" middleware group. Make something great!!
|
*/
Route::get('/password/change', [PasswordResetController::class, 'showResetForm'])->name('password.change');
Route::post('/password/change', [PasswordResetController::class, 'resetPassword'])->name('change.password');
Route::view('/notification', 'notification')->name('notification.view');

require __DIR__.'/bridge-web.php';

// routes/api.php
Route::get('/', function () {
    return response()->json([
        'version' => '<<??',
        'status' => 'running'
    ]);
});


