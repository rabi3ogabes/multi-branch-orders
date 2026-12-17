<?php

use App\Http\Controllers\Api\V1\Auth\WhatsAppLinkController;
use App\Http\Controllers\Webhooks\WhatsAppWebhookController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| WhatsApp (loaded by WhatsAppServiceProvider)
|--------------------------------------------------------------------------
| The Meta webhook is stateless: no session, no CSRF, no auth. Its POST is
| trusted only when X-Hub-Signature-256 matches the app secret.
*/

Route::prefix('webhooks/whatsapp')->name('webhooks.whatsapp.')->middleware('throttle:whatsapp-webhook')->group(function () {
    Route::get('/', [WhatsAppWebhookController::class, 'verify'])->name('verify');
    Route::post('/', [WhatsAppWebhookController::class, 'receive'])->name('receive');
});

// Customer web app: trade a WhatsApp ordering link for a session (same answer as OTP verify).
Route::prefix('api/v1')->name('api.v1.')->middleware('api')->group(function () {
    Route::post('auth/whatsapp-link', WhatsAppLinkController::class)->middleware('throttle:10,1')->name('auth.whatsapp-link');
});
