<?php

use App\Http\Controllers\Api\V1\Customer\CartController;
use App\Http\Middleware\EnsureClientApp;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| API v1: marketing (customer app)
|--------------------------------------------------------------------------
| Loaded by MarketingTriggersServiceProvider under /api/v1 with the api
| middleware, like routes/api.php.
*/

Route::middleware(['auth:sanctum', EnsureClientApp::class.':customer'])->group(function () {
    // The server copy of the cart, for the abandoned-cart reminder.
    Route::put('me/cart', [CartController::class, 'update'])->middleware('throttle:60,1')->name('me.cart.update');
    Route::delete('me/cart', [CartController::class, 'destroy'])->name('me.cart.destroy');
});
