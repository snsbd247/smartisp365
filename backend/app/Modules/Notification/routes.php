<?php

use App\Modules\Notification\Http\Controllers\AlertController;
use App\Modules\Notification\Http\Controllers\CustomerDeviceController;
use App\Modules\Notification\Http\Controllers\MailController;
use App\Modules\Notification\Http\Controllers\MobileVerifyController;
use App\Modules\Notification\Http\Controllers\NotificationController;
use App\Modules\Notification\Http\Controllers\SmsController;
use App\Modules\Notification\Http\Controllers\SmsDeliveryController;
use App\Modules\Notification\Http\Controllers\SmsSettingsController;
use App\Modules\Notification\Http\Controllers\TelegramController;
use App\Modules\Notification\Http\Controllers\TelegramWebhookController;
use Illuminate\Support\Facades\Route;

// /api/v1/studio/{alerts,telegram}
Route::middleware('panel:studio')->prefix('studio')->group(function () {
    Route::middleware('can:health.view')->group(function () {
        Route::get('alerts', [AlertController::class, 'index']);
        Route::get('alerts/active', [AlertController::class, 'active']);
    });
    Route::middleware('can:settings.manage')->group(function () {
        Route::get('mail', [MailController::class, 'show']);
        Route::put('mail', [MailController::class, 'update']);
        Route::post('mail/test', [MailController::class, 'test'])->middleware('throttle:sensitive');
    });
    Route::middleware('can:health.manage')->group(function () {
        Route::post('alerts/{alert}/acknowledge', [AlertController::class, 'acknowledge'])->whereNumber('alert');
        Route::get('telegram', [TelegramController::class, 'show']);
        Route::put('telegram', [TelegramController::class, 'update']);
        Route::put('telegram/events', [TelegramController::class, 'events']);
        Route::put('telegram/escalation', [TelegramController::class, 'escalation']);
        Route::post('telegram/test', [TelegramController::class, 'test'])->middleware('throttle:sensitive');
        Route::put('telegram/webhook', [TelegramController::class, 'webhook'])->middleware('throttle:sensitive');
        Route::put('telegram/summary', [SmsSettingsController::class, 'summary'])->middleware('throttle:sensitive');
    });

    // SMS (ধাপ ৪)
    Route::middleware('can:sms.view')->group(function () {
        Route::get('sms/logs', [SmsController::class, 'logs']);
        Route::get('sms/summary', [SmsController::class, 'summary']);
        Route::get('sms/batches', [SmsController::class, 'batches']);
        Route::get('sms/templates', [SmsSettingsController::class, 'templates']);
    });
    Route::middleware('can:sms.send')->group(function () {
        Route::post('sms/preview', [SmsController::class, 'preview']);
        Route::post('sms/send', [SmsController::class, 'send'])->middleware('throttle:sensitive');
        Route::post('sms/batches/{batch}/cancel', [SmsController::class, 'cancel'])->whereNumber('batch');
    });
    Route::middleware('can:settings.manage')->group(function () {
        Route::get('sms-settings', [SmsSettingsController::class, 'show']);
        Route::put('sms-settings', [SmsSettingsController::class, 'update']);
        Route::post('sms-settings/test', [SmsSettingsController::class, 'test'])->middleware('throttle:sensitive');
        Route::get('sms-settings/balance', [SmsSettingsController::class, 'balance']);
        Route::post('sms-templates', [SmsSettingsController::class, 'storeTemplate']);
        Route::put('sms-templates/{template}', [SmsSettingsController::class, 'updateTemplate'])->whereNumber('template');
        Route::delete('sms-templates/{template}', [SmsSettingsController::class, 'destroyTemplate'])->whereNumber('template');
    });

    // KYC: মোবাইল যাচাই
    Route::middleware('can:customers.manage')->group(function () {
        Route::post('customers/{customer}/mobile-otp', [MobileVerifyController::class, 'send'])->whereNumber('customer')->middleware('throttle:sensitive');
        Route::post('customers/{customer}/mobile-verify', [MobileVerifyController::class, 'verify'])->whereNumber('customer')->middleware('throttle:sensitive');
    });
});

// কাস্টমার অ্যাপের push token — /api/v1/customer/devices
Route::middleware('panel:customer')->prefix('customer')->group(function () {
    Route::post('devices', [CustomerDeviceController::class, 'store'])->middleware('throttle:sensitive');
    Route::delete('devices', [CustomerDeviceController::class, 'destroy']);
});

// Telegram এ লেখা কমান্ড (গোপন টোকেন দিয়ে, লগিন ছাড়া)
Route::post('telegram/{token}', TelegramWebhookController::class)->middleware('throttle:device');

// প্রোভাইডারের ডেলিভারি রিপোর্ট (টোকেন দিয়ে, লগিন ছাড়া)
Route::post('sms/dlr/{token}', [SmsDeliveryController::class, 'store'])->middleware('throttle:device');

// নিজের নোটিফিকেশন (বেল) — Studio, স্টাফ, রিসেলার
foreach (['studio', 'staff', 'reseller'] as $panel) {
    Route::middleware("panel:{$panel}")->prefix($panel)->group(function () {
        Route::get('notifications', [NotificationController::class, 'index']);
        Route::post('notifications/read', [NotificationController::class, 'read']);
    });
}
