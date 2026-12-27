<?php

namespace App\Http\Controllers\Api\V1\Auth;

use App\Domain\Identity\CustomerSignUp;
use App\Domain\Identity\DeviceRegistry;
use App\Domain\Identity\Otp\OtpNotSent;
use App\Domain\Identity\Otp\OtpResult;
use App\Domain\Identity\Otp\OtpService;
use App\Http\Controllers\Api\V1\Auth\Concerns\IssuesSession;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\RequestOtpRequest;
use App\Http\Requests\Api\V1\VerifyOtpRequest;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Validation\ValidationException;

/**
 * Phone sign-in for all three apps: request a code, then verify it for a
 * device token. Customers are created on first sign-in; staff and drivers
 * must already exist (invited from the admin panel).
 */
class OtpController extends Controller
{
    use IssuesSession;

    public function __construct(
        private readonly OtpService $otp,
        private readonly CustomerSignUp $signUp,
    ) {}

    public function request(RequestOtpRequest $request): JsonResponse
    {
        $app = $request->app();

        // Staff/driver apps: don't send codes to numbers that can't sign in,
        // but answer the same way so the endpoint can't be used to probe numbers.
        // A decoy code is still recorded, so verify answers the same way too.
        $canSignIn = $app->allowsSignUp() || $this->findMember($request->phone(), $app->roles()) !== null;

        try {
            $timing = $this->otp->issue($request->phone(), $request->channel(), app()->getLocale(), $request->ip(), deliver: $canSignIn);
        } catch (OtpNotSent $e) {
            report($e);

            // Anyone may sign up as a customer, so saying it failed gives nothing
            // away. In the staff apps it would tell a stranger the number is registered.
            if ($app->allowsSignUp()) {
                $this->otp->retire($request->phone());
                throw ValidationException::withMessages(['phone' => __('otp.not_sent')]);
            }

            $timing = $e->timing;
        }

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
            throw ValidationException::withMessages(['code' => match ($result) {
                OtpResult::Invalid => __('otp.invalid'),
                OtpResult::Expired => __('otp.expired'),
                OtpResult::TooManyAttempts => __('otp.too_many_attempts'),
                OtpResult::Locked => __('otp.locked', ['minutes' => $this->otp->lockedFor($phone)]),
            }]);
        }

        $user = $this->findMember($phone, $app->roles());

        if ($user === null && $app->allowsSignUp()) {
            $name = $request->input('name');
            $user = $this->signUp->forPhone($phone, is_string($name) && $name !== '' ? $name : null);
        }

        if ($user === null || ! $user->is_active) {
            throw ValidationException::withMessages(['phone' => __('otp.not_allowed')]);
        }

        return $this->issueSession($request, $user, $app, $devices, $user->wasRecentlyCreated);
    }

    /**
     * @param  list<string>  $roles
     */
    private function findMember(string $phone, array $roles): ?User
    {
        return User::where('phone', $phone)->role($roles)->first();
    }
}
