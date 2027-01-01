<?php

use App\Modules\Field\Http\Controllers\ConnectionRequestController;
use App\Modules\Field\Http\Controllers\OutageController;
use App\Modules\Field\Http\Controllers\ServiceRequestController;
use App\Modules\Field\Http\Controllers\StaffWorkOrderController;
use App\Modules\Field\Http\Controllers\WorkOrderController;
use Illuminate\Support\Facades\Route;

Route::middleware('panel:studio')->prefix('studio')->group(function () {
    Route::middleware('can:field.view')->group(function () {
        Route::get('field/counts', [ConnectionRequestController::class, 'counts']);
        Route::get('field/settings', [ConnectionRequestController::class, 'settings']);
        Route::get('connection-requests', [ConnectionRequestController::class, 'index']);
        Route::get('connection-requests/{connection}', [ConnectionRequestController::class, 'show'])->whereNumber('connection');
        Route::get('service-requests', [ServiceRequestController::class, 'index']);
        Route::get('service-requests/{service}', [ServiceRequestController::class, 'show'])->whereNumber('service');
        foreach (['approve', 'reschedule', 'reject'] as $action) { // কে পারবে তা অনুরোধের ধরন ধরে, কন্ট্রোলারে
            Route::post("service-requests/{service}/{$action}", [ServiceRequestController::class, $action])->whereNumber('service');
        }
        Route::get('work-orders', [WorkOrderController::class, 'index']);
        Route::get('work-orders/options', [WorkOrderController::class, 'options']);
        Route::get('work-orders/report', [WorkOrderController::class, 'report']);
        Route::get('work-orders/{order}', [WorkOrderController::class, 'show'])->whereNumber('order');
        Route::get('work-order-photos/{photo}', [WorkOrderController::class, 'photo'])->whereNumber('photo');
    });
    Route::middleware('can:field.manage')->group(function () {
        Route::post('connection-requests', [ConnectionRequestController::class, 'store']);
        Route::put('connection-requests/{connection}', [ConnectionRequestController::class, 'update'])->whereNumber('connection');
        foreach (['schedule', 'approve', 'reject', 'reopen', 'finish'] as $action) {
            Route::post("connection-requests/{connection}/{$action}", [ConnectionRequestController::class, $action])->whereNumber('connection');
        }
        Route::post('work-orders', [WorkOrderController::class, 'store']);
        Route::put('work-orders/{order}', [WorkOrderController::class, 'update'])->whereNumber('order');
        foreach (['assign', 'note', 'photos', 'complete', 'cancel', 'reopen'] as $action) {
            Route::post("work-orders/{order}/{$action}", [WorkOrderController::class, $action])->whereNumber('order');
        }
    });
    Route::put('field/settings', [ConnectionRequestController::class, 'updateSettings'])->middleware('can:settings.manage');

    Route::middleware('can:outages.view')->group(function () {
        Route::get('outages', [OutageController::class, 'index']);
        Route::get('outages/map', [OutageController::class, 'map']);
        Route::get('outages/{outage}', [OutageController::class, 'show'])->whereNumber('outage');
    });
    Route::middleware('can:outages.manage')->group(function () {
        Route::get('outages/options', [OutageController::class, 'options']);
        Route::post('outages/preview', [OutageController::class, 'preview']);
        Route::post('outages', [OutageController::class, 'store']);
        Route::put('outages/{outage}', [OutageController::class, 'update'])->whereNumber('outage');
        Route::post('outages/{outage}/resolve', [OutageController::class, 'resolve'])->whereNumber('outage');
    });
});

// স্টাফ অ্যাপ → আজকের কাজ (নিজের নামে দেওয়া) ও নতুন কানেকশনের আবেদন
Route::middleware('panel:staff')->prefix('staff')->group(function () {
    Route::get('work-orders', [StaffWorkOrderController::class, 'index']);
    Route::get('work-orders/{id}', [StaffWorkOrderController::class, 'show'])->whereNumber('id');
    Route::post('work-orders/{id}/checkin', [StaffWorkOrderController::class, 'checkIn'])->whereNumber('id');
    Route::post('work-orders/{id}/otp', [StaffWorkOrderController::class, 'otp'])->whereNumber('id')->middleware('throttle:sensitive');
    foreach (['failed', 'photos', 'note', 'materials', 'complete'] as $action) {
        Route::post("work-orders/{id}/{$action}", [StaffWorkOrderController::class, $action])->whereNumber('id');
    }
    Route::get('work-order-photos/{photo}', [StaffWorkOrderController::class, 'photo'])->whereNumber('photo');
    Route::get('connection-requests', [ConnectionRequestController::class, 'staffIndex']);
    Route::post('connection-requests', [ConnectionRequestController::class, 'staffStore']);
    Route::get('connection-options', [ConnectionRequestController::class, 'options']);
});

// ওয়েবসাইট: প্যাকেজ ও নতুন কানেকশনের আবেদন (লগিন ছাড়া)
Route::prefix('public')->middleware('throttle:public')->group(function () {
    Route::get('connection-options', [ConnectionRequestController::class, 'options']);
    Route::post('connection-requests', [ConnectionRequestController::class, 'publicStore'])->middleware('throttle:sensitive');
});
