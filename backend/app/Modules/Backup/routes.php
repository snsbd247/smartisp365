<?php

use App\Modules\Backup\Http\Controllers\BackupController;
use Illuminate\Support\Facades\Route;

// /api/v1/studio/backups/...
Route::middleware('panel:studio')->prefix('studio/backups')->group(function () {
    Route::middleware('can:backup.view')->group(function () {
        Route::get('/', [BackupController::class, 'index']);
        Route::get('status', [BackupController::class, 'status']);
    });
    Route::middleware('can:backup.manage')->group(function () {
        Route::post('/', [BackupController::class, 'store']);
        Route::get('{backup}/download', [BackupController::class, 'download'])->whereNumber('backup');
        Route::put('telegram', [BackupController::class, 'updateTelegram']);
        Route::post('telegram/test', [BackupController::class, 'testTelegram'])->middleware('throttle:sensitive');
        // শুধু সুপার এডমিন, পাসওয়ার্ড দিয়ে (কন্ট্রোলারে যাচাই)
        Route::post('key', [BackupController::class, 'createKey'])->middleware('throttle:sensitive');
        Route::post('key/reveal', [BackupController::class, 'revealKey'])->middleware('throttle:sensitive');
    });
});
