<?php

use Illuminate\Support\Facades\Route;

// React Admin Panel (SPA)।
// frontend/ এ `npm run build` করলে আউটপুট যায় backend/public/app এ।
// api/, sanctum/, up, app/ (স্ট্যাটিক ফাইল) বাদে সব পাথ SPA এর index.html পাবে,
// যাতে React Router নিজেই রাউটিং করতে পারে (যেমন /smartisp/billing/invoices)।
Route::get('/{any?}', function () {
    $index = public_path('app/index.html');

    abort_unless(is_file($index), 503, 'Frontend build পাওয়া যায়নি। frontend/ ফোল্ডারে `npm run build` চালান।');

    return response()->file($index, [
        'Content-Type' => 'text/html; charset=UTF-8',
        'Cache-Control' => 'no-cache, no-store, must-revalidate',
    ]);
})->where('any', '^(?!api/|sanctum/|up$|app/).*$');
