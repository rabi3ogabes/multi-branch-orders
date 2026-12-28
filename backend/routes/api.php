<?php

use App\Http\Controllers\Api\V1\AddressController;
use App\Http\Controllers\Api\V1\AppReleaseController;
use App\Http\Controllers\Api\V1\AppThemeController;
use App\Http\Controllers\Api\V1\Auth\OtpController;
use App\Http\Controllers\Api\V1\Auth\SessionController;
use App\Http\Controllers\Api\V1\BranchControlController;
use App\Http\Controllers\Api\V1\BranchController;
use App\Http\Controllers\Api\V1\BranchDriverController;
use App\Http\Controllers\Api\V1\BranchOrderController;
use App\Http\Controllers\Api\V1\BranchReportController;
use App\Http\Controllers\Api\V1\BranchStockController;
use App\Http\Controllers\Api\V1\BrandController;
use App\Http\Controllers\Api\V1\Customer\BadgeController;
use App\Http\Controllers\Api\V1\Customer\CouponController;
use App\Http\Controllers\Api\V1\Customer\DeleteAccountController;
use App\Http\Controllers\Api\V1\Customer\FoodCourtController;
use App\Http\Controllers\Api\V1\Customer\LoyaltyController;
use App\Http\Controllers\Api\V1\Customer\NotificationPreferencesController;
use App\Http\Controllers\Api\V1\Customer\ProfileController;
use App\Http\Controllers\Api\V1\Customer\RatingController;
use App\Http\Controllers\Api\V1\Customer\ReorderController;
use App\Http\Controllers\Api\V1\Customer\RewardController;
use App\Http\Controllers\Api\V1\Customer\StampCardController;
use App\Http\Controllers\Api\V1\Customer\StorefrontController;
use App\Http\Controllers\Api\V1\Customer\TrackingController;
use App\Http\Controllers\Api\V1\Customer\TrackingRouteController;
use App\Http\Controllers\Api\V1\DemoAccountsController;
use App\Http\Controllers\Api\V1\DeviceController;
use App\Http\Controllers\Api\V1\Driver\DriverEarningsController;
use App\Http\Controllers\Api\V1\Driver\DriverLocationController;
use App\Http\Controllers\Api\V1\Driver\DriverOfferController;
use App\Http\Controllers\Api\V1\Driver\DriverOrderController;
use App\Http\Controllers\Api\V1\Driver\DriverProfileController;
use App\Http\Controllers\Api\V1\Driver\DriverTripController;
use App\Http\Controllers\Api\V1\HealthController;
use App\Http\Controllers\Api\V1\MapTilesController;
use App\Http\Controllers\Api\V1\Marketing\MarketingOpenController;
use App\Http\Controllers\Api\V1\MenuController;
use App\Http\Controllers\Api\V1\OfferController;
use App\Http\Controllers\Api\V1\OrderController;
use App\Http\Controllers\Api\V1\Partner\PartnerLoyaltyController;
use App\Http\Controllers\Api\V1\PushConfigController;
use App\Http\Controllers\Api\V1\QuoteController;
use App\Http\Controllers\Api\V1\StaffBranchController;
use App\Http\Controllers\Api\V1\StaffOrderController;
use App\Http\Controllers\Api\V1\VehicleController;
use App\Http\Controllers\Api\V1\ZoneController;
use App\Http\Middleware\AuthenticateLoyaltyPartner;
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
    Route::get('demo/accounts', DemoAccountsController::class)->middleware('throttle:60,1')->name('demo.accounts');

    // Phone sign-in.
    Route::prefix('auth/otp')->name('auth.otp.')->group(function () {
        Route::post('request', [OtpController::class, 'request'])->middleware('throttle:otp')->name('request');
        Route::post('verify', [OtpController::class, 'verify'])->middleware('throttle:otp-verify')->name('verify');
    });

    // Public catalogue: browsing needs no account.
    Route::get('brands', [BrandController::class, 'index'])->name('brands.index');
    Route::get('offers', OfferController::class)->name('offers.index');
    Route::get('app-theme', AppThemeController::class)->name('app-theme');
    Route::get('map-tiles', MapTilesController::class)->middleware('throttle:60,1')->name('map-tiles');
    Route::get('push-config', PushConfigController::class)->middleware('throttle:60,1')->name('push-config');
    Route::get('app-release', AppReleaseController::class)->middleware('throttle:60,1')->name('app-release');
    Route::get('brands/{brand:slug}', [BrandController::class, 'show'])->name('brands.show');
    Route::get('branches/{branch}', [BranchController::class, 'show'])->name('branches.show');
    Route::get('branches/{branch}/menu', MenuController::class)->name('branches.menu');
    Route::get('branches/{branch}/pickup-times', [BranchController::class, 'pickupTimes'])->name('branches.pickup-times');
    Route::get('zones/lookup', ZoneController::class)->name('zones.lookup');

    // Customer web app: food court, storefront and the public tracking link.
    Route::get('foodcourt', FoodCourtController::class)->middleware('throttle:120,1')->name('foodcourt');
    Route::get('brands/{brand:slug}/storefront', StorefrontController::class)->middleware('throttle:120,1')->name('brands.storefront');
    Route::get('track/{code}', TrackingController::class)->middleware('throttle:60,1')->name('track');
    Route::get('track/{code}/route', TrackingRouteController::class)->middleware('throttle:30,1')->name('track.route');

    // Campaign tracking: the app (push tap) or the web app (?mc= link) reports an
    // opened marketing message. Public, always 204.
    Route::post('marketing/opens', MarketingOpenController::class)->middleware('throttle:30,1')->name('marketing.opens');

    // Loyalty partners (the drive-thru): the shared points balance, server to
    // server, every call signed with the partner's secret.
    Route::prefix('partners/loyalty')->name('partners.loyalty.')
        ->middleware([AuthenticateLoyaltyPartner::class, 'throttle:240,1'])
        ->group(function () {
            Route::post('balance', [PartnerLoyaltyController::class, 'balance'])->name('balance');
            Route::post('earn', [PartnerLoyaltyController::class, 'earn'])->name('earn');
            Route::post('redeem', [PartnerLoyaltyController::class, 'redeem'])->name('redeem');
            Route::post('reverse', [PartnerLoyaltyController::class, 'reverse'])->name('reverse');
        });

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
        Route::post('orders/{order:code}/on-the-way', [OrderController::class, 'onTheWay'])->middleware('throttle:20,1')->name('orders.on_the_way');
        Route::post('orders/{order:code}/arrived', [OrderController::class, 'arrived'])->middleware('throttle:20,1')->name('orders.arrived');
        Route::post('orders/{order:code}/location', [OrderController::class, 'located'])->middleware('throttle:15,1')->name('orders.located');

        // Customer app only (token ability app:customer): profile, wallet,
        // notification preferences, reorder and ratings.
        Route::middleware(EnsureClientApp::class.':customer')->group(function () {
            Route::patch('me', ProfileController::class)->name('me.update');
            Route::delete('me', DeleteAccountController::class)->middleware('throttle:5,1')->name('me.destroy');
            Route::get('me/loyalty', LoyaltyController::class)->name('me.loyalty');
            Route::get('me/rewards', [RewardController::class, 'index'])->name('me.rewards');
            Route::post('me/rewards/{reward}/claim', [RewardController::class, 'claim'])->whereNumber('reward')->middleware('throttle:20,1')->name('me.rewards.claim');
            Route::get('me/stamps', StampCardController::class)->name('me.stamps');
            Route::get('me/badges', BadgeController::class)->name('me.badges');
            Route::get('me/coupons', CouponController::class)->name('me.coupons');
            Route::get('me/vehicles', [VehicleController::class, 'index'])->name('vehicles.index');
            Route::post('me/vehicles', [VehicleController::class, 'store'])->middleware('throttle:20,1')->name('vehicles.store');
            Route::delete('me/vehicles/{vehicle}', [VehicleController::class, 'destroy'])->whereNumber('vehicle')->name('vehicles.destroy');
            Route::get('me/notification-preferences', [NotificationPreferencesController::class, 'show'])->name('me.notification_preferences');
            Route::put('me/notification-preferences', [NotificationPreferencesController::class, 'update'])->name('me.notification_preferences.update');
            Route::post('orders/{order:code}/reorder', ReorderController::class)->name('orders.reorder');
            Route::post('orders/{order:code}/rating', RatingController::class)->middleware('throttle:10,1')->name('orders.rating');
        });

        // Restaurant app (token ability app:restaurant; another branch answers 404).
        Route::middleware(EnsureClientApp::class.':restaurant')->group(function () {
            Route::get('staff/branches', StaffBranchController::class)->name('staff.branches');
            Route::get('staff/orders', StaffOrderController::class)->name('staff.orders');
            Route::get('branches/{branch}/orders', [BranchOrderController::class, 'index'])->name('branches.orders');
            Route::get('branches/{branch}/orders/history', [BranchOrderController::class, 'history'])->name('branches.orders.history');
            Route::post('orders/{order:code}/status', [BranchOrderController::class, 'update'])->name('orders.status');
            Route::get('branches/{branch}/drivers', [BranchDriverController::class, 'index'])->name('branches.drivers');
            Route::post('orders/{order:code}/driver', [BranchDriverController::class, 'assign'])->middleware('throttle:30,1')->name('orders.driver');
            Route::post('branches/{branch}/controls', BranchControlController::class)->name('branches.controls');
            Route::get('branches/{branch}/stock', [BranchStockController::class, 'index'])->name('branches.stock');
            Route::post('branches/{branch}/stock', [BranchStockController::class, 'update'])->name('branches.stock.update');
            Route::get('branches/{branch}/kpis', [BranchReportController::class, 'kpis'])->name('branches.kpis');
            Route::get('branches/{branch}/cash-summary', [BranchReportController::class, 'cash'])->name('branches.cash');
        });

        // Driver app (token ability app:driver and a driver account; another
        // driver's trip or order answers 404).
        Route::middleware(EnsureClientApp::class.':driver')->prefix('driver')->name('driver.')->group(function () {
            Route::get('me', [DriverProfileController::class, 'me'])->name('me');
            Route::post('status', [DriverProfileController::class, 'status'])->name('status');
            Route::post('locations', [DriverLocationController::class, 'store'])->middleware('throttle:30,1')->name('locations');

            Route::get('offers/current', [DriverOfferController::class, 'current'])->name('offers.current');
            Route::post('offers/{offer}/accept', [DriverOfferController::class, 'accept'])->whereNumber('offer')->name('offers.accept');
            Route::post('offers/{offer}/decline', [DriverOfferController::class, 'decline'])->whereNumber('offer')->name('offers.decline');

            Route::get('trips/current', [DriverTripController::class, 'current'])->name('trips.current');
            Route::post('trips/{trip}/arrived-branch', [DriverTripController::class, 'arrivedBranch'])->whereNumber('trip')->name('trips.arrived_branch');
            Route::post('trips/{trip}/pickup', [DriverTripController::class, 'pickup'])->whereNumber('trip')->name('trips.pickup');

            Route::post('orders/{code}/arrived', [DriverOrderController::class, 'arrived'])->name('orders.arrived');
            Route::post('orders/{code}/deliver', [DriverOrderController::class, 'deliver'])->name('orders.deliver');
            Route::post('orders/{code}/fail', [DriverOrderController::class, 'fail'])->name('orders.fail');

            Route::get('earnings', [DriverEarningsController::class, 'earnings'])->name('earnings');
            Route::get('shifts', [DriverEarningsController::class, 'shifts'])->name('shifts');
            Route::get('cash', [DriverEarningsController::class, 'cash'])->name('cash');
        });
    });
});
