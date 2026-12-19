<?php

use App\Http\Controllers\v1\Bridge\BridgeCallbackController;
use Illuminate\Support\Facades\Route;

// Browser landing pages for Bridge's hosted terms/KYC redirects (no user session).
Route::middleware([\App\Http\Middleware\LoadBridgeSettings::class, 'throttle:30,1'])->group(function () {
    // Final landing page after hosted KYC.
    Route::get('/bridge/callback', [BridgeCallbackController::class, 'show'])->name('bridge.callback');
    // Terms accepted: creates the Bridge customer, then redirects the browser to hosted KYC.
    Route::get('/bridge/callback/{token}', [BridgeCallbackController::class, 'terms'])
        ->where('token', '[0-9]+\.[0-9]+\.[a-f0-9]{64}')->name('bridge.callback.terms');
});
