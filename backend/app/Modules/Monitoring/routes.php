<?php

use App\Modules\Monitoring\Http\Controllers\HealthController;
use Illuminate\Support\Facades\Route;

Route::middleware(['panel:studio', 'can:health.view'])->get('studio/health', HealthController::class);
