<?php

use App\Modules\Gis\Http\Controllers\GisController;
use App\Modules\Gis\Http\Controllers\SpliceController;
use App\Modules\Gis\Http\Controllers\StaffGisController;
use Illuminate\Support\Facades\Route;

Route::middleware('panel:studio')->prefix('studio/gis')->group(function () {
    Route::middleware('can:gis.view')->group(function () {
        Route::get('map', [GisController::class, 'map']);
        Route::get('impact', [GisController::class, 'impact'])->middleware('can:customers.view');
        Route::get('trace/{service}', [GisController::class, 'trace'])->whereNumber('service')->middleware('can:customers.view');
        Route::get('nodes/{node}', [GisController::class, 'node'])->whereNumber('node');
        Route::get('cables', [GisController::class, 'cables']);
        Route::get('cables/{cable}', [GisController::class, 'showCable'])->whereNumber('cable');
        Route::get('splitters', [SpliceController::class, 'splitters']);
        Route::get('settings', [GisController::class, 'settings']);
    });
    Route::middleware('can:gis.manage')->group(function () {
        Route::get('services', [GisController::class, 'services'])->middleware('can:customers.view');
        Route::post('nodes', [GisController::class, 'storeNode']);
        Route::put('nodes/{node}', [GisController::class, 'updateNode'])->whereNumber('node');
        Route::delete('nodes/{node}', [GisController::class, 'destroyNode'])->whereNumber('node');
        Route::post('nodes/{node}/splitters', [SpliceController::class, 'storeSplitter'])->whereNumber('node');
        Route::post('nodes/{node}/splices', [SpliceController::class, 'store'])->whereNumber('node');
        Route::post('nodes/{node}/through', [SpliceController::class, 'through'])->whereNumber('node');
        Route::put('splitters/{splitter}', [SpliceController::class, 'updateSplitter'])->whereNumber('splitter');
        Route::delete('splitters/{splitter}', [SpliceController::class, 'destroySplitter'])->whereNumber('splitter');
        Route::delete('splices/{splice}', [SpliceController::class, 'destroy'])->whereNumber('splice');
        Route::post('cables', [GisController::class, 'storeCable']);
        Route::put('cables/{cable}', [GisController::class, 'updateCable'])->whereNumber('cable');
        Route::delete('cables/{cable}', [GisController::class, 'destroyCable'])->whereNumber('cable');
        Route::post('cables/{cable}/split', [GisController::class, 'splitCable'])->whereNumber('cable');
        Route::put('cores/{core}', [GisController::class, 'updateCore'])->whereNumber('core');
    });
    Route::put('settings', [GisController::class, 'updateSettings'])->middleware('can:settings.manage');
    Route::put('customers/{customer}/location', [GisController::class, 'customerLocation'])->whereNumber('customer')->middleware('can:customers.manage');
});

Route::middleware('panel:staff')->prefix('staff')->group(function () {
    Route::get('gis/nodes', [StaffGisController::class, 'nearby']);
    Route::post('gis/nodes', [StaffGisController::class, 'store']);
    Route::get('gis/trace/{service}', [StaffGisController::class, 'trace'])->whereNumber('service');
    Route::put('customers/{customer}/location', [StaffGisController::class, 'customerLocation'])->whereNumber('customer');
});
