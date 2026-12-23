<?php

use App\Modules\Inventory\Http\Controllers\CatalogController;
use App\Modules\Inventory\Http\Controllers\DeviceController;
use App\Modules\Inventory\Http\Controllers\InventoryReportController;
use App\Modules\Inventory\Http\Controllers\PurchaseController;
use App\Modules\Inventory\Http\Controllers\SaleController;
use App\Modules\Inventory\Http\Controllers\StaffInventoryController;
use App\Modules\Inventory\Http\Controllers\StockController;
use Illuminate\Support\Facades\Route;

// ধাপ ৬: ইনভেন্টরি ও প্রোডাক্ট বিক্রি (architecture.md §৫)
Route::middleware('panel:studio')->prefix('studio')->group(function () {
    Route::middleware('can:inventory.view')->prefix('inventory')->group(function () {
        Route::get('options', [CatalogController::class, 'options']);
        Route::get('summary', [StockController::class, 'summary']);
        Route::get('categories', [CatalogController::class, 'categories']);
        Route::get('products', [CatalogController::class, 'products']);
        Route::get('warehouses', [CatalogController::class, 'warehouses']);
        Route::get('stock', [StockController::class, 'balances']);
        Route::get('movements', [StockController::class, 'movements']);
        Route::get('serials', [StockController::class, 'serials']);
        Route::get('purchases', [PurchaseController::class, 'index']);
        Route::get('purchases/{order}', [PurchaseController::class, 'show'])->whereNumber('order');
        Route::get('vendors', [PurchaseController::class, 'vendors']);
        Route::get('vendors/{vendor}/ledger', [PurchaseController::class, 'ledger'])->whereNumber('vendor');
        Route::get('sales', [SaleController::class, 'index']);
        Route::get('sales/{sale}', [SaleController::class, 'show'])->whereNumber('sale');
        Route::get('devices', [DeviceController::class, 'index']);
        Route::get('reports/{report}', [InventoryReportController::class, 'show'])->whereIn('report', InventoryReportController::KEYS);
        Route::get('reports/{report}/export', [InventoryReportController::class, 'export'])->whereIn('report', InventoryReportController::KEYS)->middleware('throttle:sensitive');
    });
    Route::get('customers/{customer}/inventory', [DeviceController::class, 'customer'])->whereNumber('customer')->middleware('can:inventory.view');

    Route::middleware('can:inventory.manage')->group(function () {
        Route::prefix('inventory')->group(function () {
            Route::post('categories', [CatalogController::class, 'storeCategory']);
            Route::put('categories/{category}', [CatalogController::class, 'updateCategory'])->whereNumber('category');
            Route::delete('categories/{category}', [CatalogController::class, 'destroyCategory'])->whereNumber('category');
            Route::post('products', [CatalogController::class, 'storeProduct']);
            Route::put('products/{product}', [CatalogController::class, 'updateProduct'])->whereNumber('product');
            Route::delete('products/{product}', [CatalogController::class, 'destroyProduct'])->whereNumber('product');
            Route::post('warehouses', [CatalogController::class, 'storeWarehouse']);
            Route::put('warehouses/{warehouse}', [CatalogController::class, 'updateWarehouse'])->whereNumber('warehouse');
            Route::post('stock/opening', [StockController::class, 'opening']);
            Route::post('stock/transfer', [StockController::class, 'transfer']);
            Route::post('stock/damage', [StockController::class, 'damage']);
            Route::post('stock/adjust', [StockController::class, 'adjust']);
            Route::post('stock/install', [StockController::class, 'install']);
            Route::post('purchases', [PurchaseController::class, 'store']);
            Route::put('purchases/{order}', [PurchaseController::class, 'update'])->whereNumber('order');
            Route::post('purchases/{order}/receive', [PurchaseController::class, 'receive'])->whereNumber('order');
            Route::post('purchases/{order}/cancel', [PurchaseController::class, 'cancel'])->whereNumber('order');
            Route::post('vendors', [PurchaseController::class, 'storeVendor']);
            Route::put('vendors/{vendor}', [PurchaseController::class, 'updateVendor'])->whereNumber('vendor');
            Route::post('vendors/{vendor}/payments', [PurchaseController::class, 'pay'])->whereNumber('vendor');
            Route::post('sales', [SaleController::class, 'store']);
            Route::post('sales/{sale}/cancel', [SaleController::class, 'cancel'])->whereNumber('sale');
            Route::put('devices/{device}', [DeviceController::class, 'update'])->whereNumber('device');
            Route::post('devices/{device}/return', [DeviceController::class, 'returnDevice'])->whereNumber('device');
            Route::post('devices/{device}/lost', [DeviceController::class, 'lost'])->whereNumber('device');
            Route::post('devices/{device}/deposit', [DeviceController::class, 'refundDeposit'])->whereNumber('device');
        });
        Route::post('customers/{customer}/devices', [DeviceController::class, 'record'])->whereNumber('customer');
    });
});

// স্টাফ অ্যাপ: নিজের হাতের মাল
Route::middleware('panel:staff')->prefix('staff/inventory')->group(function () {
    Route::get('/', [StaffInventoryController::class, 'index']);
    Route::post('install', [StaffInventoryController::class, 'install']);
});
