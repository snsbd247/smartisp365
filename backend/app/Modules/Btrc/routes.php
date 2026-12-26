<?php

use App\Modules\Btrc\Http\Controllers\LogController;
use App\Modules\Btrc\Http\Controllers\LookupController;
use App\Modules\Btrc\Http\Controllers\NatPlanController;
use Illuminate\Support\Facades\Route;

// ধাপ ১০: BTRC লগ (architecture.md §৮)। শুধু সব ব্রাঞ্চের ইউজার; খোঁজার আগে আবার 2FA কোড।
Route::middleware(['panel:studio', 'btrc'])->prefix('studio/btrc')->group(function () {
    Route::middleware('can:btrc.search')->group(function () {
        Route::post('unlock', [LookupController::class, 'unlock'])->middleware('throttle:sensitive');
        Route::get('lookups', [LookupController::class, 'index']);
        Route::middleware('btrc:unlock')->group(function () {
            Route::post('lookup/ip', [LookupController::class, 'ip']);
            Route::post('lookup/customer', [LookupController::class, 'customer']);
            Route::get('lookups/{lookup}', [LookupController::class, 'show'])->whereNumber('lookup');
            Route::get('lookups/{lookup}/export', [LookupController::class, 'export'])->whereNumber('lookup');
            Route::get('syslog', [LogController::class, 'syslog']);
        });
    });
    Route::middleware('can:btrc.view')->group(function () {
        Route::get('sources', [LogController::class, 'sources']);
        Route::get('storage', [LogController::class, 'storage']);
        Route::get('archives', [LogController::class, 'archives']);
        Route::get('month', [LogController::class, 'month']);
        Route::get('settings', [LogController::class, 'settings']);
        Route::get('nat-plans', [NatPlanController::class, 'index']);
        Route::get('nat-plans/{plan}/blocks', [NatPlanController::class, 'blocks'])->whereNumber('plan');
    });
    Route::middleware('can:btrc.manage')->group(function () {
        Route::post('sources', [LogController::class, 'storeSource']);
        Route::put('sources/{source}', [LogController::class, 'updateSource'])->whereNumber('source');
        Route::delete('sources/{source}', [LogController::class, 'destroySource'])->whereNumber('source');
        Route::post('sources/{source}/configure', [LogController::class, 'configure'])->whereNumber('source');
        Route::put('settings', [LogController::class, 'updateSettings']);
        Route::post('archives/verify', [LogController::class, 'verify'])->middleware('throttle:sensitive');
        Route::get('archives/{archive}/download', [LogController::class, 'downloadArchive'])->whereNumber('archive')->middleware('btrc:unlock');
        Route::post('nat-plans', [NatPlanController::class, 'store']);
        Route::put('nat-plans/{plan}', [NatPlanController::class, 'update'])->whereNumber('plan');
        Route::post('nat-plans/{plan}/activate', [NatPlanController::class, 'activate'])->whereNumber('plan');
        Route::post('nat-plans/{plan}/stop', [NatPlanController::class, 'stop'])->whereNumber('plan');
        Route::delete('nat-plans/{plan}', [NatPlanController::class, 'destroy'])->whereNumber('plan');
        Route::get('nat-plans/{plan}/script', [NatPlanController::class, 'script'])->whereNumber('plan');
    });
});
