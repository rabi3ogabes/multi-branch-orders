<?php

namespace App\Http\Controllers\Api\V1;

use App\Domain\Customers\Models\Address;
use App\Domain\Customers\Models\Customer;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\StoreAddressRequest;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;

/**
 * Saved delivery addresses ("Home", "Work").
 */
class AddressController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $customer = $this->customer($request);

        return response()->json([
            'data' => $customer->addresses()->orderByDesc('is_default')->latest('id')->get()->map(fn (Address $a) => self::present($a)),
        ]);
    }

    public function store(StoreAddressRequest $request): JsonResponse
    {
        $customer = $this->customer($request);

        $address = DB::transaction(function () use ($request, $customer) {
            $first = ! $customer->addresses()->exists();
            $default = $first || $request->boolean('is_default');
            if ($default) {
                $customer->addresses()->update(['is_default' => false]);
            }

            return $customer->addresses()->create([...$request->validated(), 'is_default' => $default])->refresh();
        });

        return response()->json(['data' => self::present($address)], 201);
    }

    public function destroy(Request $request, int $address): Response
    {
        $this->customer($request)->addresses()->whereKey($address)->firstOrFail()->delete();

        return response()->noContent();
    }

    private function customer(Request $request): Customer
    {
        /** @var User $user */
        $user = $request->user();

        return Customer::for($user);
    }

    /**
     * @return array<string, mixed>
     */
    private static function present(Address $a): array
    {
        return [
            'id' => $a->id,
            'label' => $a->label,
            'location' => ['lat' => $a->lat, 'lng' => $a->lng],
            'zone' => $a->zone,
            'street' => $a->street,
            'building' => $a->building,
            'floor' => $a->floor,
            'apartment' => $a->apartment,
            'directions' => $a->directions,
            'phone' => $a->phone,
            'car_plate' => $a->car_plate,
            'is_default' => $a->is_default,
        ];
    }
}
