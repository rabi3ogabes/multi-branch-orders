<?php

namespace App\Http\Controllers\Api\V1\Customer;

use App\Domain\Customers\AccountDeletion;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/** DELETE /me: the customer deletes their account from the app (204), unless an order is in progress (409). */
class DeleteAccountController extends Controller
{
    public function __invoke(Request $request, AccountDeletion $deletion): Response|JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        if ($deletion->hasActiveOrder($user)) {
            return response()->json([
                'message' => __('customer.account.active_order'),
                'errors' => ['account' => [__('customer.account.active_order')]],
            ], 409);
        }

        $deletion->delete($user);

        return response()->noContent();
    }
}
