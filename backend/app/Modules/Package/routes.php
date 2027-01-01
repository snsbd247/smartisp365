<?php

use App\Modules\Package\Http\Controllers\PackageController;
use Illuminate\Support\Facades\Route;

Route::middleware('panel:studio')->prefix('studio/packages')->group(function () {
    Route::get('/', [PackageController::class, 'index'])->middleware('can:packages.view');
    Route::get('upsell', [PackageController::class, 'upsell'])->middleware('can:packages.view');
    Route::middleware('can:packages.manage')->group(function () {
        Route::put('upsell', [PackageController::class, 'updateUpsell']);
        Route::post('/', [PackageController::class, 'store']);
        Route::put('{package}', [PackageController::class, 'update']);
        Route::delete('{package}', [PackageController::class, 'destroy']);
    });
});
