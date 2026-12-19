<?php

use App\Modules\Notification\Http\Controllers\AlertController;
use App\Modules\Notification\Http\Controllers\TelegramController;
use Illuminate\Support\Facades\Route;

// /api/v1/studio/{alerts,telegram}
Route::middleware('panel:studio')->prefix('studio')->group(function () {
    Route::middleware('can:health.view')->group(function () {
        Route::get('alerts', [AlertController::class, 'index']);
        Route::get('alerts/active', [AlertController::class, 'active']);
    });
    Route::middleware('can:health.manage')->group(function () {
        Route::post('alerts/{alert}/acknowledge', [AlertController::class, 'acknowledge'])->whereNumber('alert');
        Route::get('telegram', [TelegramController::class, 'show']);
        Route::put('telegram', [TelegramController::class, 'update']);
        Route::post('telegram/test', [TelegramController::class, 'test'])->middleware('throttle:sensitive');
    });
});
