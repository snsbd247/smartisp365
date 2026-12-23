<?php

use App\Modules\Monitoring\Http\Controllers\HealthController;
use App\Modules\Monitoring\Http\Controllers\NocController;
use Illuminate\Support\Facades\Route;

Route::middleware(['panel:studio', 'can:health.view'])->get('studio/health', HealthController::class);
Route::middleware(['panel:studio', 'can:network.view'])->get('studio/noc', NocController::class);
