<?php

use App\Modules\Portal\Http\Controllers\NoticeController;
use App\Modules\Portal\Http\Controllers\PortalController;
use App\Modules\Portal\Http\Controllers\PortalRequestController;
use App\Modules\Portal\Http\Controllers\PortalTicketController;
use Illuminate\Support\Facades\Route;

// কাস্টমার পোর্টাল (/account) — /api/v1/customer/...
Route::middleware('panel:customer')->prefix('customer')->group(function () {
    Route::get('home', [PortalController::class, 'home']);
    Route::get('services/{id}/live', [PortalController::class, 'live'])->whereNumber('id')->middleware('throttle:device');
    Route::get('services/{id}/connection', [PortalController::class, 'connection'])->whereNumber('id');
    Route::get('services/{id}/device', [PortalController::class, 'device'])->whereNumber('id');
    Route::get('services/{id}/sessions', [PortalController::class, 'sessions'])->whereNumber('id');
    Route::get('invoices', [PortalController::class, 'invoices']);
    Route::get('invoices/{id}', [PortalController::class, 'invoice'])->whereNumber('id');
    Route::get('payments', [PortalController::class, 'payments']);
    Route::get('payments/{id}', [PortalController::class, 'payment'])->whereNumber('id');
    Route::get('ledger', [PortalController::class, 'ledger']);
    Route::get('referral', [PortalController::class, 'referral']);
    Route::get('requests', [PortalRequestController::class, 'index']);
    Route::get('requests/options', [PortalRequestController::class, 'options']);
    Route::post('requests/package', [PortalRequestController::class, 'changePackage'])->middleware('throttle:sensitive');
    Route::post('requests/transfer', [PortalRequestController::class, 'transfer'])->middleware('throttle:sensitive');
    Route::post('requests/{id}/cancel', [PortalRequestController::class, 'cancel'])->whereNumber('id');
    Route::post('alt-mobile', [PortalRequestController::class, 'altMobile'])->middleware('throttle:sensitive');

    Route::get('tickets', [PortalTicketController::class, 'index']);
    Route::get('tickets/options', [PortalTicketController::class, 'options']);
    Route::post('tickets', [PortalTicketController::class, 'store'])->middleware('throttle:sensitive');
    Route::get('tickets/{id}', [PortalTicketController::class, 'show'])->whereNumber('id');
    Route::post('tickets/{id}/comments', [PortalTicketController::class, 'comment'])->whereNumber('id')->middleware('throttle:sensitive');
    Route::post('tickets/{id}/reopen', [PortalTicketController::class, 'reopen'])->whereNumber('id');
    Route::post('tickets/{id}/rating', [PortalTicketController::class, 'rate'])->whereNumber('id');
    Route::get('ticket-files/{attachment}', [PortalTicketController::class, 'file'])->whereNumber('attachment');
});

// Studio → পোর্টালের নোটিশ ও সার্ভার
Route::middleware(['panel:studio', 'can:portal.manage'])->prefix('studio')->group(function () {
    Route::get('portal-notices', [NoticeController::class, 'index']);
    Route::post('portal-notices', [NoticeController::class, 'store']);
    Route::put('portal-notices/{notice}', [NoticeController::class, 'update'])->whereNumber('notice');
    Route::delete('portal-notices/{notice}', [NoticeController::class, 'destroy'])->whereNumber('notice');
    Route::post('media-servers', [NoticeController::class, 'storeMedia']);
    Route::put('media-servers/{server}', [NoticeController::class, 'updateMedia'])->whereNumber('server');
    Route::delete('media-servers/{server}', [NoticeController::class, 'destroyMedia'])->whereNumber('server');
});

// রিসেলার প্যানেলের নোটিশ
Route::middleware('panel:reseller')->prefix('reseller')->group(function () {
    Route::get('notices', [NoticeController::class, 'reseller']);
});
