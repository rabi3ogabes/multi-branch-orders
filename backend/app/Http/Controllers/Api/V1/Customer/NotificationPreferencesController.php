<?php

namespace App\Http\Controllers\Api\V1\Customer;

use App\Domain\Customers\Models\Customer;
use App\Domain\Notifications\Preferences\CustomerPreferences;
use App\Domain\Notifications\Push\TopicSubscriptions;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * The customer's notification switches: order updates (push, WhatsApp,
 * e-mail) and marketing (push, WhatsApp), plus whether they stopped
 * WhatsApp (replied STOP) and the business number to message. PUT takes any
 * subset of the switches and answers like GET.
 */
class NotificationPreferencesController extends Controller
{
    public function show(Request $request, CustomerPreferences $preferences): JsonResponse
    {
        return response()->json(['data' => $preferences->toArray($this->customer($request))]);
    }

    public function update(Request $request, CustomerPreferences $preferences, TopicSubscriptions $topics): JsonResponse
    {
        /** @var array<string, array<string, bool>> $input */
        $input = $request->validate([
            'order_updates' => ['sometimes', 'array:push,whatsapp,email'],
            'order_updates.push' => ['sometimes', 'boolean'],
            'order_updates.whatsapp' => ['sometimes', 'boolean'],
            'order_updates.email' => ['sometimes', 'boolean'],
            'marketing' => ['sometimes', 'array:push,whatsapp'],
            'marketing.push' => ['sometimes', 'boolean'],
            'marketing.whatsapp' => ['sometimes', 'boolean'],
        ]);

        $customer = $this->customer($request);
        if ($preferences->update($customer, $input)) {
            $topics->sync($customer);
        }

        return response()->json(['data' => $preferences->toArray($customer->refresh()->load('user'))]);
    }

    private function customer(Request $request): Customer
    {
        /** @var User $user */
        $user = $request->user();

        return Customer::for($user)->setRelation('user', $user);
    }
}
