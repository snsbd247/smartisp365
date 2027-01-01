<?php

use App\Modules\Olt\Http\Controllers\DeviceController;
use App\Modules\Olt\Http\Controllers\OnuController;
use Illuminate\Support\Facades\Route;

// ধাপ ৯: OLT, ONU ও managed switch (architecture.md §৭ ড)

Route::middleware('panel:studio')->prefix('studio')->group(function () {
    // কাস্টমারের প্রোফাইলে তার ONU
    Route::middleware('can:customers.view')->prefix('services/{service}')->whereNumber('service')->group(function () {
        Route::get('onu', [OnuController::class, 'service']);
        Route::get('onu/{onu}/live', [OnuController::class, 'serviceLive'])->whereNumber('onu')->middleware('throttle:live');
    });

    Route::prefix('network')->group(function () {
        Route::middleware('can:network.view')->group(function () {
            Route::get('devices', [DeviceController::class, 'index']);
            Route::get('devices/{device}', [DeviceController::class, 'show'])->whereNumber('device');
            Route::get('devices/{device}/ports', [DeviceController::class, 'ports'])->whereNumber('device');
            Route::get('devices/{device}/ports/{port}/live', [DeviceController::class, 'live'])->whereNumber(['device', 'port'])->middleware('throttle:live');
            Route::get('devices/{device}/pons', [DeviceController::class, 'pons'])->whereNumber('device');
            Route::get('devices/{device}/macs', [DeviceController::class, 'macs'])->whereNumber('device')->middleware('throttle:sensitive');
            Route::post('devices/{device}/ping', [DeviceController::class, 'ping'])->whereNumber('device')->middleware('throttle:sensitive');
            Route::post('devices/{device}/poll', [DeviceController::class, 'poll'])->whereNumber('device');
            Route::get('onus', [OnuController::class, 'index']);
            Route::get('onus/summary', [OnuController::class, 'summary']);
            Route::get('onus/{onu}', [OnuController::class, 'show'])->whereNumber('onu');
            Route::get('onus/{onu}/live', [OnuController::class, 'live'])->whereNumber('onu')->middleware('throttle:live');
            Route::get('devices/{device}/onu-command', [DeviceController::class, 'commandResult'])->whereNumber('device');
            Route::get('olt-settings', [DeviceController::class, 'settings']);
        });
        Route::middleware('can:network.manage')->group(function () {
            Route::get('device-profiles', [DeviceController::class, 'profiles']);
            Route::post('devices', [DeviceController::class, 'store']);
            Route::post('devices/test', [DeviceController::class, 'test'])->middleware('throttle:sensitive');
            Route::put('devices/{device}/status', [DeviceController::class, 'status'])->whereNumber('device');
            Route::put('devices/{device}', [DeviceController::class, 'update'])->whereNumber('device');
            Route::delete('devices/{device}', [DeviceController::class, 'destroy'])->whereNumber('device');
            Route::put('devices/{device}/ports/{port}', [DeviceController::class, 'watch'])->whereNumber(['device', 'port']);
            Route::get('devices/{device}/probe', [DeviceController::class, 'probe'])->whereNumber('device')->middleware('throttle:sensitive');
            Route::post('devices/{device}/walk', [DeviceController::class, 'walk'])->whereNumber('device')->middleware('throttle:sensitive');
            Route::put('onus/{onu}/link', [OnuController::class, 'link'])->whereNumber('onu');
            Route::post('onus/{onu}/reboot', [OnuController::class, 'reboot'])->whereNumber('onu');
            Route::get('device-commands', [DeviceController::class, 'commands']);
            Route::post('devices/{device}/onu-command', [DeviceController::class, 'onuCommand'])->whereNumber('device')->middleware('throttle:sensitive');
            Route::put('olt-settings', [DeviceController::class, 'updateSettings']);
        });
    });
});

// স্টাফ অ্যাপ: কাস্টমারের বাসায় দাঁড়িয়ে সিগন্যাল দেখা
Route::middleware(['panel:staff', 'throttle:live'])->get('staff/services/{service}/onu/{onu}/live', [OnuController::class, 'serviceLive'])->whereNumber(['service', 'onu']);
