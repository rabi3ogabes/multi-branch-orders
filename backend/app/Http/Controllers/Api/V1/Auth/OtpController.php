<?php

namespace App\Http\Controllers\Api\V1\Auth;

use App\Domain\Identity\DeviceRegistry;
use App\Domain\Identity\Enums\Role;
use App\Domain\Identity\Enums\UserType;
use App\Domain\Identity\Otp\OtpResult;
use App\Domain\Identity\Otp\OtpService;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\RequestOtpRequest;
use App\Http\Requests\Api\V1\VerifyOtpRequest;
use App\Http\Resources\V1\UserResource;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Phone sign-in for all three apps: request a code, then verify it for a
 * device token. Customers are created on first sign-in; staff and drivers
 * must already exist (invited from the admin panel).
 */
class OtpController extends Controller
{
    public function __construct(private readonly OtpService $otp) {}

    public function request(RequestOtpRequest $request): JsonResponse
    {
        $app = $request->app();

        // Staff/driver apps: don't send codes to numbers that can't sign in,
        // but answer the same way so the endpoint can't be used to probe numbers.
        $canSignIn = $app->allowsSignUp() || $this->findMember($request->phone(), $app->roles()) !== null;

        $timing = $canSignIn
            ? $this->otp->issue($request->phone(), $request->channel(), app()->getLocale(), $request->ip())
            : ['expires_in' => (int) config('platform.otp.ttl_seconds'), 'resend_in' => (int) config('platform.otp.resend_after_seconds')];

        return response()->json(['data' => [
            'phone' => $request->phone(),
            'channel' => $request->channel()->value,
            ...$timing,
        ]], 202);
    }

    public function verify(VerifyOtpRequest $request, DeviceRegistry $devices): JsonResponse
    {
        $phone = $request->phone();
        $app = $request->app();

        $result = $this->otp->verify($phone, $request->string('code')->toString());
        if ($result !== OtpResult::Valid) {
            throw ValidationException::withMessages(['code' => __('otp.'.match ($result) {
                OtpResult::Invalid => 'invalid',
                OtpResult::Expired => 'expired',
                OtpResult::TooManyAttempts => 'too_many_attempts',
            })]);
        }

        $user = $this->findMember($phone, $app->roles());

        if ($user === null && $app->allowsSignUp()) {
            $user = $this->signUpCustomer($phone, $request->input('name'));
        }

        if ($user === null || ! $user->is_active) {
            throw ValidationException::withMessages(['phone' => __('otp.not_allowed')]);
        }

        $user->forceFill([
            'phone_verified_at' => $user->phone_verified_at ?? now(),
            'last_login_at' => now(),
        ])->save();

        $token = $user->createToken($request->string('device_name')->toString(), [$app->ability()]);

        if ($request->filled('fcm_token')) {
            $devices->register(
                $user,
                $request->string('fcm_token')->toString(),
                $request->string('platform')->toString(),
                $app->value,
                $token->accessToken->getKey(),
                $request->input('app_version'),
                app()->getLocale(),
            );
        }

        $user->load('branches');

        return response()->json(['data' => [
            'token' => $token->plainTextToken,
            'token_type' => 'Bearer',
            'is_new' => $user->wasRecentlyCreated,
            'user' => (new UserResource($user))->resolve($request),
        ]]);
    }

    /**
     * @param  list<string>  $roles
     */
    private function findMember(string $phone, array $roles): ?User
    {
        return User::where('phone', $phone)->role($roles)->first();
    }

    private function signUpCustomer(string $phone, mixed $name): User
    {
        return DB::transaction(function () use ($phone, $name): User {
            $user = User::firstOrCreate(['phone' => $phone], [
                'name' => is_string($name) && $name !== '' ? $name : '',
                'type' => UserType::Customer,
                'locale' => app()->getLocale(),
                'is_active' => true,
            ]);
            // An existing staff or driver phone becomes a customer too: one
            // person, one account, several roles.
            $user->assignRole(Role::Customer->value);

            return $user;
        });
    }
}
