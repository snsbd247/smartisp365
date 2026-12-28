<?php

use App\Modules\Network\Http\Controllers\IpPoolController;
use App\Modules\Network\Http\Controllers\RouterController;
use App\Modules\Network\Http\Controllers\RouterGraphController;
use App\Modules\Network\Http\Controllers\RouterPullController;
use App\Modules\Network\Http\Controllers\SessionController;
use App\Modules\Network\Http\Controllers\VoucherController;
use Illuminate\Support\Facades\Route;

// ধাপ ৮: MikroTik রাউটার, অনলাইন তালিকা, Hotspot ভাউচার (architecture.md §৫)

// ওয়েবসাইট ও Hotspot লগিন পেজ থেকে ভাউচার কেনা
Route::middleware('throttle:public')->group(function () {
    Route::get('public/hotspot', [VoucherController::class, 'shop']);
    Route::post('public/hotspot/buy', [VoucherController::class, 'buy']);
});

// রাউটার নিজে আনে: ভাউচার (Public IP না থাকলে) ও Hotspot পেজের ফাইল
Route::post('router/pull', [RouterPullController::class, 'pull'])->middleware('throttle:router');
Route::get('router/setup/{token}', [RouterPullController::class, 'setup'])->where('token', '[A-Za-z0-9]{40}')->middleware('throttle:public');
Route::get('router/hotspot/{router}/{file}', [RouterPullController::class, 'file'])->whereNumber('router')->where('file', '[a-z0-9]+\.[a-z]+')->middleware('throttle:public');

// পোর্টাল → আমার WiFi কোড
Route::middleware('panel:customer')->get('customer/vouchers', [VoucherController::class, 'mine']);

Route::middleware('panel:studio')->prefix('studio')->group(function () {
    Route::get('network/routers/options', [RouterController::class, 'options']); // কানেকশনের ফর্মে; শুধু নাম

    // এক কানেকশনের অবস্থা: কাস্টমারের প্রোফাইলে
    Route::middleware('can:customers.view')->prefix('services/{service}')->whereNumber('service')->group(function () {
        Route::get('network', [SessionController::class, 'show']);
        Route::get('live', [SessionController::class, 'live'])->middleware('throttle:live');
    });
    Route::middleware('can:customers.manage')->prefix('services/{service}')->whereNumber('service')->group(function () {
        Route::post('kick', [SessionController::class, 'kick']);
        Route::post('resync', [SessionController::class, 'resync']);
    });

    Route::get('customers/{customer}/vouchers', [VoucherController::class, 'ofCustomer'])->whereNumber('customer')->middleware('can:customers.view');

    Route::prefix('network')->group(function () {
        Route::middleware('can:network.view')->group(function () {
            Route::get('routers', [RouterController::class, 'index']);
            Route::get('routers/{router}/interfaces', [RouterController::class, 'interfaces'])->whereNumber('router');
            Route::get('routers/{router}/traffic', [RouterController::class, 'traffic'])->whereNumber('router')->middleware('throttle:live');
            // ইন্টারফেস গ্রাফ: জমা করা RX/TX
            Route::get('routers/{router}/graph-interfaces', [RouterGraphController::class, 'index'])->whereNumber('router');
            Route::get('routers/{router}/graph/{interface}', [RouterGraphController::class, 'graph'])->whereNumber(['router', 'interface']);
            Route::get('routers/{router}/audit', [SessionController::class, 'audit'])->whereNumber('router');
            Route::post('routers/{router}/poll', [RouterController::class, 'poll'])->whereNumber('router');
            Route::get('sessions', [SessionController::class, 'index']);
            Route::get('summary', [SessionController::class, 'summary']);
            Route::get('sync', [SessionController::class, 'sync']);
            Route::get('usage', [SessionController::class, 'usage']);
            Route::get('ip-pools', [IpPoolController::class, 'index']);
            Route::get('ip-pools/{pool}/addresses', [IpPoolController::class, 'addresses'])->whereNumber('pool');
            Route::get('vouchers', [VoucherController::class, 'index']);
            Route::get('vouchers/options', [VoucherController::class, 'options']);
            Route::get('voucher-batches', [VoucherController::class, 'batches']);
            Route::get('voucher-sales', [VoucherController::class, 'sales']);
            Route::get('settings', [RouterController::class, 'settings']);
        });
        Route::middleware('can:network.manage')->group(function () {
            Route::put('routers/{router}/graph/{interface}/watch', [RouterGraphController::class, 'watch'])->whereNumber(['router', 'interface']);
            Route::post('routers', [RouterController::class, 'store']);
            Route::post('routers/test', [RouterController::class, 'test'])->middleware('throttle:sensitive');
            Route::put('routers/{router}', [RouterController::class, 'update'])->whereNumber('router');
            Route::put('routers/{router}/status', [RouterController::class, 'status'])->whereNumber('router');
            Route::put('routers/{router}/mode', [RouterController::class, 'mode'])->whereNumber('router');
            Route::post('routers/{router}/retry', [RouterController::class, 'retry'])->whereNumber('router');
            Route::delete('routers/{router}', [RouterController::class, 'destroy'])->whereNumber('router');
            Route::get('routers/{router}/scripts', [RouterController::class, 'scripts'])->whereNumber('router');
            Route::post('routers/{router}/hotspot-setup', [RouterController::class, 'hotspotSetup'])->whereNumber('router');
            Route::get('routers/{router}/login-page', [RouterController::class, 'loginPage'])->whereNumber('router');
            Route::post('routers/{router}/audit', [SessionController::class, 'auditFix'])->whereNumber('router');
            Route::get('routers/{router}/audit/export', [SessionController::class, 'auditExport'])->whereNumber('router');
            Route::post('ip-pools', [IpPoolController::class, 'store']);
            Route::put('ip-pools/{pool}', [IpPoolController::class, 'update'])->whereNumber('pool');
            Route::delete('ip-pools/{pool}', [IpPoolController::class, 'destroy'])->whereNumber('pool');
            Route::put('settings', [RouterController::class, 'updateSettings']);
            Route::post('voucher-batches', [VoucherController::class, 'store']);
            Route::get('voucher-batches/{batch}/print', [VoucherController::class, 'print'])->whereNumber('batch');
            Route::post('vouchers/{voucher}/disable', [VoucherController::class, 'disable'])->whereNumber('voucher');
        });
        Route::post('voucher-sales', [VoucherController::class, 'sell'])->middleware('can:billing.collect');
    });
});
