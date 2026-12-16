<?php

use App\Http\Controllers\Api\V1\Auth\OtpController;
use App\Http\Controllers\Api\V1\Auth\SessionController;
use App\Http\Controllers\Api\V1\BranchController;
use App\Http\Controllers\Api\V1\BrandController;
use App\Http\Controllers\Api\V1\DeviceController;
use App\Http\Controllers\Api\V1\HealthController;
use App\Http\Controllers\Api\V1\MenuController;
use App\Http\Controllers\Api\V1\ZoneController;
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

    Route::middleware('auth:sanctum')->group(function () {
        Route::get('me', [SessionController::class, 'me'])->name('me');
        Route::post('auth/logout', [SessionController::class, 'logout'])->name('auth.logout');

        Route::post('devices', [DeviceController::class, 'store'])->name('devices.store');
        Route::delete('devices', [DeviceController::class, 'destroy'])->name('devices.destroy');
    });
});
