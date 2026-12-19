<?php

namespace App\Http\Controllers\Api\V1;

use App\Domain\Customers\Models\Customer;
use App\Domain\Customers\Models\Vehicle;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\StoreVehicleRequest;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * The customer's cars for drive-thru ("White Land Cruiser · 123456").
 */
class VehicleController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        return response()->json([
            'data' => $this->customer($request)->vehicles()->orderByDesc('is_default')->latest('id')->get()->map(fn (Vehicle $v) => self::present($v)),
        ]);
    }

    public function store(StoreVehicleRequest $request): JsonResponse
    {
        $customer = $this->customer($request);
        $car = Vehicle::clean($request->validated());
        if ($customer->vehicles()->where('plate', $car['plate'])->exists()) {
            throw ValidationException::withMessages(['plate' => __('customer.vehicles.duplicate')]);
        }
        if ($customer->vehicles()->count() >= Vehicle::MAX_PER_CUSTOMER) {
            throw ValidationException::withMessages(['plate' => __('customer.vehicles.too_many', ['max' => Vehicle::MAX_PER_CUSTOMER])]);
        }

        $vehicle = DB::transaction(function () use ($request, $customer, $car) {
            $default = ! $customer->vehicles()->exists() || $request->boolean('is_default');
            if ($default) {
                $customer->vehicles()->update(['is_default' => false]);
            }

            return $customer->vehicles()->create([...$car, 'is_default' => $default])->refresh();
        });

        return response()->json(['data' => self::present($vehicle)], 201);
    }

    public function destroy(Request $request, int $vehicle): Response
    {
        $customer = $this->customer($request);
        DB::transaction(function () use ($customer, $vehicle) {
            $car = $customer->vehicles()->whereKey($vehicle)->firstOrFail();
            $car->delete();
            // The next car up becomes the default.
            if ($car->is_default) {
                $customer->vehicles()->latest('id')->first()?->update(['is_default' => true]);
            }
        });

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
    private static function present(Vehicle $v): array
    {
        return [
            'id' => $v->id,
            'plate' => $v->plate,
            'color' => $v->color,
            'make' => $v->make,
            'is_default' => $v->is_default,
        ];
    }
}
