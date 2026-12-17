<?php

use Illuminate\Support\Facades\Route;
use Tmoh\OrangeMoney\Http\Controllers\CallbackController;
use Tmoh\OrangeMoney\Http\Middleware\VerifyOrangeAuthorization;

Route::prefix(trim((string) config('orange-money.callback.path'), '/'))
    ->middleware(VerifyOrangeAuthorization::class)
    ->group(function (): void {
        Route::post('notifications', [CallbackController::class, 'transaction'])->name('orange-money.notifications');
        Route::post('mandates/activation/notifications', [CallbackController::class, 'mandate'])->name('orange-money.mandates');
        Route::post('orangeMoneyProvTest', [CallbackController::class, 'provisioningTest'])->name('orange-money.prov-test');
        // Some subscriptions require a callback URL ending with /notifications.
        Route::post('notifications/orangeMoneyProvTest', [CallbackController::class, 'provisioningTest']);
    });
