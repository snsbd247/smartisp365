<?php

use Illuminate\Support\Facades\Route;

// সব রাউট /api/v1 প্রিফিক্সে (bootstrap/app.php → apiPrefix)
// মডিউলের রাউট: app/Modules/<Module>/routes.php

Route::get('/health', function () {
    return response()->json([
        'success' => true,
        'data' => [
            'app' => config('app.name'),
            'time' => now()->toIso8601String(),
        ],
        'message' => 'OK',
    ]);
});

require app_path('Modules/Core/routes.php');
require app_path('Modules/Customer/routes.php');
require app_path('Modules/Package/routes.php');
require app_path('Modules/Billing/routes.php');
require app_path('Modules/Backup/routes.php');
require app_path('Modules/Notification/routes.php');
require app_path('Modules/Monitoring/routes.php');
require app_path('Modules/Report/routes.php');
require app_path('Modules/Support/routes.php');
require app_path('Modules/Portal/routes.php');
require app_path('Modules/Payment/routes.php');
require app_path('Modules/Inventory/routes.php');
require app_path('Modules/Accounts/routes.php');
require app_path('Modules/Network/routes.php');
require app_path('Modules/Olt/routes.php');
require app_path('Modules/Field/routes.php');
require app_path('Modules/Gis/routes.php');
require app_path('Modules/Hrm/routes.php');
require app_path('Modules/Cms/routes.php');
require app_path('Modules/Integration/routes.php');
require app_path('Modules/Btrc/routes.php');
