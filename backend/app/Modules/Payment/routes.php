<?php

use App\Modules\Payment\Http\Controllers\GatewaySettingsController;
use App\Modules\Payment\Http\Controllers\MfsController;
use App\Modules\Payment\Http\Controllers\MfsReceiveController;
use App\Modules\Payment\Http\Controllers\OnlineTransactionController;
use App\Modules\Payment\Http\Controllers\PayController;
use Illuminate\Support\Facades\Route;

// ধাপ ৫: অনলাইন পেমেন্ট ও পার্সোনাল bKash/Nagad ইনবক্স (architecture.md §৫)

// লগিন ছাড়া: ওয়েবসাইটের Quick Pay, ফলাফলের পেজ
Route::middleware('throttle:public')->group(function () {
    Route::get('public/pay/options', [PayController::class, 'options']);
    Route::get('public/quick-pay', [PayController::class, 'lookup']);
    Route::post('public/quick-pay', [PayController::class, 'quickPay']);
});
Route::get('public/pay/status/{ref}', [PayController::class, 'status'])->where('ref', '[A-Za-z0-9]{6,30}')->middleware('throttle:pay-status');

// গেটওয়ে থেকে কাস্টমারের ব্রাউজার ফেরে (bKash/Nagad GET, SSLCommerz POST) ও SSLCommerz এর IPN
Route::match(['get', 'post'], 'pay/callback/{gateway}/{ref}', [PayController::class, 'callback'])
    ->whereIn('gateway', ['bkash', 'nagad', 'sslcommerz', 'test'])->where('ref', '[A-Za-z0-9]{6,30}');
Route::post('pay/ipn/{gateway}', [PayController::class, 'ipn'])->whereIn('gateway', ['sslcommerz']);
Route::get('pay/test/{ref}', [PayController::class, 'testPage'])->where('ref', '[A-Za-z0-9]{6,30}');

// Android ফোনের SMS forwarder (ডিভাইসের টোকেন দিয়ে)
Route::post('mfs/inbox', [MfsReceiveController::class, 'store'])->middleware('throttle:device');

// কাস্টমার পোর্টাল
Route::middleware('panel:customer')->prefix('customer')->group(function () {
    Route::post('pay', [PayController::class, 'portalPay'])->middleware('throttle:sensitive');
});

// Studio
Route::middleware('panel:studio')->prefix('studio')->group(function () {
    Route::middleware('can:billing.view')->group(function () {
        Route::get('online-payments', [OnlineTransactionController::class, 'index']);
        Route::get('online-payments/summary', [OnlineTransactionController::class, 'summary']);
        Route::get('mfs/messages', [MfsController::class, 'messages']);
        Route::get('mfs/summary', [MfsController::class, 'summary']);
        Route::post('mfs/parse', [MfsController::class, 'parse']);
    });
    Route::middleware('can:billing.collect')->group(function () {
        Route::post('online-payments/{transaction}/verify', [OnlineTransactionController::class, 'verify'])->whereNumber('transaction')->middleware('throttle:sensitive');
        Route::post('mfs/messages/{id}/approve', [MfsController::class, 'approve'])->whereNumber('id');
        Route::post('mfs/messages/{id}/reject', [MfsController::class, 'reject'])->whereNumber('id');
    });
    Route::middleware('can:settings.manage')->group(function () {
        Route::get('payment-settings', [GatewaySettingsController::class, 'show']);
        Route::put('payment-settings', [GatewaySettingsController::class, 'update']);
        Route::post('payment-settings/test/{gateway}', [GatewaySettingsController::class, 'test'])->middleware('throttle:sensitive');
        Route::get('mfs/devices', [MfsController::class, 'devices']);
        Route::post('mfs/devices', [MfsController::class, 'storeDevice']);
        Route::put('mfs/devices/{device}', [MfsController::class, 'updateDevice'])->whereNumber('device');
        Route::post('mfs/devices/{device}/token', [MfsController::class, 'tokenDevice'])->whereNumber('device');
        Route::delete('mfs/devices/{device}', [MfsController::class, 'destroyDevice'])->whereNumber('device');
    });
});
