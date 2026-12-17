<?php

namespace App\Http\Controllers\Api\V1\Customer;

use App\Domain\Customers\Models\Customer;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Customer\UpdateProfileRequest;
use App\Http\Resources\V1\UserResource;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/** C10: the customer edits their profile; answers like GET /me. */
class ProfileController extends Controller
{
    public function __invoke(UpdateProfileRequest $request): UserResource
    {
        /** @var User $user */
        $user = $request->user();
        $input = $request->validated();
        $customer = Customer::for($user);

        DB::transaction(function () use ($user, $customer, $input) {
            $user->fill(array_intersect_key($input, array_flip(['name', 'locale'])))->save();
            $customer->fill(array_intersect_key($input, array_flip(['push_opt_in', 'wa_opt_in', 'birthday'])))->save();
        });

        app()->setLocale($user->locale);

        return new UserResource($user->refresh()->load('branches'));
    }
}
