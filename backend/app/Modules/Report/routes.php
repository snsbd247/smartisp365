<?php

use App\Modules\Report\Http\Controllers\ReportController;
use App\Modules\Report\Services\ReportService;
use Illuminate\Support\Facades\Route;

// রিপোর্ট (বকেয়া, কালেকশন, এলাকা, প্যাকেজ, রিসেলার, নতুন/বন্ধ, মেয়াদ, BTRC) — JSON ও Excel
Route::middleware(['panel:studio', 'can:reports.view'])->prefix('studio/reports')->group(function () {
    Route::get('executive', [ReportController::class, 'executive']);
    Route::get('templates', [ReportController::class, 'templates']);
    Route::post('templates', [ReportController::class, 'storeTemplate']);
    Route::put('templates/{template}', [ReportController::class, 'updateTemplate'])->whereNumber('template');
    Route::delete('templates/{template}', [ReportController::class, 'destroyTemplate'])->whereNumber('template');
    Route::get('{report}', [ReportController::class, 'show'])->whereIn('report', ReportService::KEYS);
    Route::get('{report}/export', [ReportController::class, 'export'])->whereIn('report', ReportService::KEYS)->middleware('throttle:sensitive');
});
