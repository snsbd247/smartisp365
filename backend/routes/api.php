<?php

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

// সব রাউট /api/v1 প্রিফিক্সে (bootstrap/app.php → apiPrefix)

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

Route::get('/user', function (Request $request) {
    return $request->user();
})->middleware('auth:sanctum');
