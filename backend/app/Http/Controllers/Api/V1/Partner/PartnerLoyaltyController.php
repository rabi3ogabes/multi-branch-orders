<?php

namespace App\Http\Controllers\Api\V1\Partner;

use App\Domain\Identity\Otp\PhoneNumber;
use App\Domain\Loyalty\Models\LoyaltyPartner;
use App\Domain\Loyalty\Partners\PartnerLoyalty;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * The shared points balance for loyalty partners (the drive-thru), server
 * to server. Every call is signed (AuthenticateLoyaltyPartner); money is in
 * minor units; `ref` is the partner's own order reference, so a call sent
 * twice changes the balance once.
 *
 * POST balance {phone, subtotal?}     → {member, balance, point_value, min_redeem_points, max_redeem_points, currency}
 * POST earn    {phone, ref, subtotal, name?} → {points, balance}
 * POST redeem  {phone, ref, points, subtotal} → {points, discount, balance}
 * POST reverse {ref, reason?}         → {points, balance}
 */
class PartnerLoyaltyController extends Controller
{
    public function __construct(private readonly PartnerLoyalty $loyalty) {}

    public function balance(Request $request): JsonResponse
    {
        $data = $request->validate(['phone' => ['required', 'string', 'max:32'], 'subtotal' => ['nullable', 'integer', 'min:0']]);

        return $this->ok([
            ...$this->loyalty->balance($this->partner($request), $this->phone($data['phone']), isset($data['subtotal']) ? (int) $data['subtotal'] : null),
            'currency' => (string) config('platform.currency'),
        ]);
    }

    public function earn(Request $request): JsonResponse
    {
        $data = $request->validate([
            'phone' => ['required', 'string', 'max:32'],
            'ref' => ['required', 'string', 'max:100'],
            'subtotal' => ['required', 'integer', 'min:0'],
            'name' => ['nullable', 'string', 'max:80'],
        ]);
        $result = $this->loyalty->earn($this->partner($request), $this->phone($data['phone']), $data['ref'], (int) $data['subtotal'], $data['name'] ?? null);

        return $this->ok($result, $result['repeated'] ? 200 : 201);
    }

    public function redeem(Request $request): JsonResponse
    {
        $data = $request->validate([
            'phone' => ['required', 'string', 'max:32'],
            'ref' => ['required', 'string', 'max:100'],
            'points' => ['required', 'integer', 'min:1'],
            'subtotal' => ['required', 'integer', 'min:0'],
        ]);
        $result = $this->loyalty->redeem($this->partner($request), $this->phone($data['phone']), $data['ref'], (int) $data['points'], (int) $data['subtotal']);

        return $this->ok($result, $result['repeated'] ? 200 : 201);
    }

    public function reverse(Request $request): JsonResponse
    {
        $data = $request->validate(['ref' => ['required', 'string', 'max:100'], 'reason' => ['nullable', 'string', 'max:120']]);

        return $this->ok($this->loyalty->reverse($this->partner($request), $data['ref'], $data['reason'] ?? null));
    }

    private function partner(Request $request): LoyaltyPartner
    {
        $partner = $request->attributes->get('loyalty_partner');
        abort_unless($partner instanceof LoyaltyPartner, 401);

        return $partner;
    }

    private function phone(string $input): string
    {
        return PhoneNumber::normalize($input) ?? throw ValidationException::withMessages(['phone' => 'This is not a valid phone number.']);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function ok(array $data, int $status = 200): JsonResponse
    {
        unset($data['repeated']);

        return response()->json(['data' => $data], $status);
    }
}
