<?php

namespace App\Domain\Dispatch;

use Illuminate\Http\JsonResponse;
use RuntimeException;

/**
 * A driver action the dispatch rules don't allow. Renders like a validation
 * error (`{message, errors: {field: [message]}}`) with its own status, so
 * the app can key on `errors.offer`, `errors.status`, `errors.otp`, ….
 */
final class DispatchError extends RuntimeException
{
    public function __construct(
        public readonly string $field,
        string $message,
        public readonly int $status,
    ) {
        parent::__construct($message);
    }

    /** 409: the offer expired, was withdrawn, or belongs to someone else. */
    public static function offer(): self
    {
        return new self('offer', __('driver.errors.offer'), 409);
    }

    /** 409: not possible in the driver's or trip's current status. */
    public static function status(?string $message = null): self
    {
        return new self('status', $message ?? __('driver.errors.status'), 409);
    }

    /** 409: some orders aren't ready for pickup yet. */
    public static function notReady(): self
    {
        return new self('status', __('driver.errors.not_ready'), 409);
    }

    /** 422: pickup codes don't match the trip's orders. */
    public static function orderCodes(): self
    {
        return new self('order_codes', __('driver.errors.order_codes'), 422);
    }

    /** 422: wrong delivery code. */
    public static function otp(int $left): self
    {
        return new self('otp', trans_choice('driver.errors.otp', $left, ['left' => $left]), 422);
    }

    /** 422: handed over without the code, where the code is required. */
    public static function codeRequired(): self
    {
        return new self('otp', __('driver.errors.code_required'), 422);
    }

    /** 429: too many wrong codes. */
    public static function otpLocked(int $minutes): self
    {
        return new self('otp', trans_choice('driver.errors.otp_locked', $minutes, ['minutes' => $minutes]), 429);
    }

    /** 422: cash amount missing on a cash order, or sent on a card order. */
    public static function cash(bool $required): self
    {
        return new self('cash_collected', __($required ? 'driver.errors.cash_required' : 'driver.errors.cash_not_allowed'), 422);
    }

    /** 422: a photo delivery without a photo. */
    public static function photo(): self
    {
        return new self('photo', __('driver.errors.photo_required'), 422);
    }

    public function render(): JsonResponse
    {
        return response()->json([
            'message' => $this->getMessage(),
            'errors' => [$this->field => [$this->getMessage()]],
        ], $this->status);
    }
}
