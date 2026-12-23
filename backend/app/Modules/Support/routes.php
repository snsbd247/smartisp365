<?php

use App\Modules\Support\Http\Controllers\ResellerTicketController;
use App\Modules\Support\Http\Controllers\StaffTicketController;
use App\Modules\Support\Http\Controllers\TicketController;
use App\Modules\Support\Http\Controllers\TicketSettingsController;
use Illuminate\Support\Facades\Route;

// Studio → সাপোর্ট → টিকেট
Route::middleware('panel:studio')->prefix('studio')->group(function () {
    Route::middleware('can:tickets.view')->group(function () {
        Route::get('tickets', [TicketController::class, 'index']);
        Route::get('tickets/counts', [TicketController::class, 'counts']);
        Route::get('tickets/options', [TicketController::class, 'options']);
        Route::get('tickets/{ticket}', [TicketController::class, 'show'])->whereNumber('ticket');
        Route::get('ticket-files/{attachment}', [TicketController::class, 'file'])->whereNumber('attachment');
        Route::get('ticket-settings', [TicketSettingsController::class, 'show']);
    });
    Route::middleware('can:tickets.manage')->group(function () {
        Route::post('tickets', [TicketController::class, 'store']);
        Route::put('tickets/{ticket}', [TicketController::class, 'update'])->whereNumber('ticket');
        Route::post('tickets/{ticket}/assign', [TicketController::class, 'assign'])->whereNumber('ticket');
        Route::post('tickets/{ticket}/status', [TicketController::class, 'status'])->whereNumber('ticket');
        Route::post('tickets/{ticket}/comments', [TicketController::class, 'comment'])->whereNumber('ticket');
        Route::post('tickets/{ticket}/rating', [TicketController::class, 'rate'])->whereNumber('ticket');
    });
    Route::middleware('can:settings.manage')->group(function () {
        Route::put('ticket-settings', [TicketSettingsController::class, 'update']);
        Route::post('ticket-categories', [TicketSettingsController::class, 'storeCategory']);
        Route::put('ticket-categories/{category}', [TicketSettingsController::class, 'updateCategory'])->whereNumber('category');
        Route::delete('ticket-categories/{category}', [TicketSettingsController::class, 'destroyCategory'])->whereNumber('category');
    });
});

// স্টাফ অ্যাপ → আজকের কাজ (শুধু নিজের নামে দেওয়া টিকেট)
Route::middleware('panel:staff')->prefix('staff')->group(function () {
    Route::get('tickets', [StaffTicketController::class, 'index']);
    Route::get('tickets/{id}', [StaffTicketController::class, 'show'])->whereNumber('id');
    Route::post('tickets/{id}/status', [StaffTicketController::class, 'status'])->whereNumber('id');
    Route::post('tickets/{id}/comments', [StaffTicketController::class, 'comment'])->whereNumber('id');
    Route::get('ticket-files/{attachment}', [StaffTicketController::class, 'file'])->whereNumber('attachment');
});

// রিসেলার প্যানেল → নিজের কাস্টমারের টিকেট
Route::middleware('panel:reseller')->prefix('reseller')->group(function () {
    Route::get('tickets', [ResellerTicketController::class, 'index']);
    Route::get('tickets/options', [ResellerTicketController::class, 'options']);
    Route::post('tickets', [ResellerTicketController::class, 'store']);
    Route::get('tickets/{ticket}', [ResellerTicketController::class, 'show'])->whereNumber('ticket');
    Route::post('tickets/{ticket}/comments', [ResellerTicketController::class, 'comment'])->whereNumber('ticket');
    Route::post('tickets/{ticket}/reopen', [ResellerTicketController::class, 'reopen'])->whereNumber('ticket');
    Route::get('ticket-files/{attachment}', [ResellerTicketController::class, 'file'])->whereNumber('attachment');
});
