<?php

namespace App\Http\Controllers\Api\V1\Auth;

use App\Domain\Customers\Models\Customer;
use App\Domain\Identity\DeviceRegistry;
use App\Domain\Identity\Enums\ClientApp;
use App\Domain\Identity\Enums\Role;
use App\Domain\Notifications\WhatsApp\Models\WhatsAppContact;
use App\Domain\Notifications\WhatsApp\OrderingLinks;
use App\Http\Controllers\Api\V1\Auth\Concerns\IssuesSession;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\WhatsAppLinkRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Validation\ValidationException;

/**
 * The customer web app opened a WhatsApp ordering link (/wa/{token}?b={brand}): trade the
 * single-use token for a customer session, exactly like OTP verify, plus where to go
 * next. The phone is verified: the customer messaged us from it.
 */
class WhatsAppLinkController extends Controller
{
    use IssuesSession;

    public function __invoke(WhatsAppLinkRequest $request, OrderingLinks $links, DeviceRegistry $devices): JsonResponse
    {
        $link = $links->redeem($request->token());
        if ($link === null) {
            return response()->json(['message' => __('whatsapp.link.gone')], 410);
        }

        $user = $link->user;
        if (! $user->is_active) {
            throw ValidationException::withMessages(['token' => __('otp.not_allowed')]);
        }

        $isNew = $user->last_login_at === null;
        $user->assignRole(Role::Customer->value);

        // They are ordering on WhatsApp: order updates may follow there, unless they said STOP.
        $contact = WhatsAppContact::query()->where('phone', $link->phone)->first();
        if ($contact !== null && $contact->user_id === null) {
            $contact->user()->associate($user)->save();
        }
        $customer = Customer::for($user);
        $customer->forceFill(['wa_opt_in' => ! ($contact?->isOptedOut() ?? false)])->save();

        $brand = $link->brand;

        return $this->issueSession($request, $user, ClientApp::Customer, $devices, $isNew, [
            'redirect' => $brand !== null && $brand->is_active ? '/b/'.$brand->slug : '/',
        ]);
    }
}
