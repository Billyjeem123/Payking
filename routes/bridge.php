<?php

use App\Http\Controllers\v1\Bridge\BridgeController;
use App\Http\Controllers\v1\Bridge\FxController;
use App\Http\Controllers\v1\Webhook\BridgeWebhookController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth:sanctum', \App\Http\Middleware\LoadBridgeSettings::class])->prefix('bridge')->name('bridge.')->group(function () {
    Route::get('capabilities', [BridgeController::class, 'capabilities'])->name('capabilities');
    Route::get('customer', [BridgeController::class, 'customer'])->name('customer');
    Route::get('operations/{id}', [BridgeController::class, 'operation'])->whereUuid('id')->name('operations.show');
    Route::get('accounts', [BridgeController::class, 'accounts'])->name('accounts.index');
    Route::get('accounts/{id}', [BridgeController::class, 'showAccount'])->whereNumber('id')->name('accounts.show');
    Route::get('accounts/{id}/history', [BridgeController::class, 'history'])->whereNumber('id')->name('accounts.history');
    Route::get('virtual-accounts', [BridgeController::class, 'accounts'])->name('virtual-accounts.index');
    Route::get('beneficiaries', [BridgeController::class, 'accounts'])->name('beneficiaries.index');
    Route::get('exchange-rates', [BridgeController::class, 'rates'])->name('rates');
    Route::get('payout-quotes/{id}', [BridgeController::class, 'quote'])->whereUuid('id')->name('quotes.show');
    Route::get('payouts', [BridgeController::class, 'payouts'])->name('payouts.index');
    Route::get('payouts/{id}', [BridgeController::class, 'payout'])->whereUuid('id')->name('payouts.show');
    // Internal multi-currency ledger and conversions at admin-set rates.
    Route::get('balances', [FxController::class, 'balances'])->name('balances.index');
    Route::get('balances/history', [FxController::class, 'history'])->name('balances.history');
    Route::get('fx/rates', [FxController::class, 'rates'])->name('fx.rates');
    Route::get('fx/quotes/{id}', [FxController::class, 'showQuote'])->whereUuid('id')->name('fx.quotes.show');
    Route::get('fx/conversions', [FxController::class, 'conversions'])->name('fx.conversions.index');
    Route::get('fx/conversions/{id}', [FxController::class, 'conversion'])->whereUuid('id')->name('fx.conversions.show');
    Route::middleware('throttle:10,1')->group(function () {
        Route::post('fx/quotes', [FxController::class, 'storeQuote'])->name('fx.quotes.store');
        Route::post('fx/conversions', [FxController::class, 'convert'])->name('fx.conversions.store');
    });
    Route::middleware('throttle:5,1')->group(function () {
        Route::post('onboarding', [BridgeController::class, 'store'])->name('onboarding.store');
        Route::post('accounts', [BridgeController::class, 'store'])->name('accounts.store');
        Route::post('virtual-accounts', [BridgeController::class, 'store'])->name('virtual-accounts.store');
        Route::post('beneficiaries', [BridgeController::class, 'store'])->name('beneficiaries.store');
        Route::delete('beneficiaries/{id}', [BridgeController::class, 'destroyBeneficiary'])->whereNumber('id')->name('beneficiaries.destroy');
        Route::post('payout-quotes', [BridgeController::class, 'store'])->name('quotes.store');
        Route::post('payouts', [BridgeController::class, 'store'])->name('payouts.store');
    });
});

Route::post('webhook/bridge', [BridgeWebhookController::class, 'store'])->middleware(\App\Http\Middleware\LoadBridgeSettings::class)->name('bridge.webhook');
