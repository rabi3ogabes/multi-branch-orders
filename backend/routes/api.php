<?php

use App\Http\Controllers\Api\V1\AddressController;
use App\Http\Controllers\Api\V1\Auth\OtpController;
use App\Http\Controllers\Api\V1\Auth\SessionController;
use App\Http\Controllers\Api\V1\BranchControlController;
use App\Http\Controllers\Api\V1\BranchController;
use App\Http\Controllers\Api\V1\BranchOrderController;
use App\Http\Controllers\Api\V1\BranchReportController;
use App\Http\Controllers\Api\V1\BranchStockController;
use App\Http\Controllers\Api\V1\BrandController;
use App\Http\Controllers\Api\V1\DeviceController;
use App\Http\Controllers\Api\V1\HealthController;
use App\Http\Controllers\Api\V1\MenuController;
use App\Http\Controllers\Api\V1\OrderController;
use App\Http\Controllers\Api\V1\QuoteController;
use App\Http\Controllers\Api\V1\StaffBranchController;
use App\Http\Controllers\Api\V1\ZoneController;
use App\Http\Middleware\EnsureClientApp;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| API v1 (consumed by the restaurant, driver and customer apps)
|--------------------------------------------------------------------------
| Every route lives under /api/v1. A breaking change ships as /api/v2 next to
| v1, so installed apps keep working until they update. See docs/openapi.yaml.
*/

Route::prefix('v1')->name('api.v1.')->group(function () {
    Route::get('health', HealthController::class)->name('health');

    // Phone sign-in.
    Route::prefix('auth/otp')->name('auth.otp.')->group(function () {
        Route::post('request', [OtpController::class, 'request'])->middleware('throttle:otp')->name('request');
        Route::post('verify', [OtpController::class, 'verify'])->middleware('throttle:10,1')->name('verify');
    });

    // Public catalogue: browsing needs no account.
    Route::get('brands', [BrandController::class, 'index'])->name('brands.index');
    Route::get('brands/{brand:slug}', [BrandController::class, 'show'])->name('brands.show');
    Route::get('branches/{branch}', [BranchController::class, 'show'])->name('branches.show');
    Route::get('branches/{branch}/menu', MenuController::class)->name('branches.menu');
    Route::get('zones/lookup', ZoneController::class)->name('zones.lookup');

    // Route + price + ETA for a cart. Signed-in or not.
    Route::post('orders/quote', QuoteController::class)->middleware('throttle:quote')->name('orders.quote');

    Route::middleware('auth:sanctum')->group(function () {
        Route::get('me', [SessionController::class, 'me'])->name('me');
        Route::post('auth/logout', [SessionController::class, 'logout'])->name('auth.logout');

        Route::post('devices', [DeviceController::class, 'store'])->name('devices.store');
        Route::delete('devices', [DeviceController::class, 'destroy'])->name('devices.destroy');

        // Customer: addresses and orders.
        Route::get('me/addresses', [AddressController::class, 'index'])->name('addresses.index');
        Route::post('me/addresses', [AddressController::class, 'store'])->name('addresses.store');
        Route::delete('me/addresses/{address}', [AddressController::class, 'destroy'])->whereNumber('address')->name('addresses.destroy');

        Route::get('orders', [OrderController::class, 'index'])->name('orders.index');
        Route::post('orders', [OrderController::class, 'store'])->middleware('throttle:10,1')->name('orders.store');
        Route::get('orders/{order:code}', [OrderController::class, 'show'])->name('orders.show');
        Route::post('orders/{order:code}/cancel', [OrderController::class, 'cancel'])->name('orders.cancel');

        // Restaurant app (token ability app:restaurant; another branch answers 404).
        Route::middleware(EnsureClientApp::class.':restaurant')->group(function () {
            Route::get('staff/branches', StaffBranchController::class)->name('staff.branches');
            Route::get('branches/{branch}/orders', [BranchOrderController::class, 'index'])->name('branches.orders');
            Route::get('branches/{branch}/orders/history', [BranchOrderController::class, 'history'])->name('branches.orders.history');
            Route::post('orders/{order:code}/status', [BranchOrderController::class, 'update'])->name('orders.status');
            Route::post('branches/{branch}/controls', BranchControlController::class)->name('branches.controls');
            Route::get('branches/{branch}/stock', [BranchStockController::class, 'index'])->name('branches.stock');
            Route::post('branches/{branch}/stock', [BranchStockController::class, 'update'])->name('branches.stock.update');
            Route::get('branches/{branch}/kpis', [BranchReportController::class, 'kpis'])->name('branches.kpis');
            Route::get('branches/{branch}/cash-summary', [BranchReportController::class, 'cash'])->name('branches.cash');
        });
    });
});
