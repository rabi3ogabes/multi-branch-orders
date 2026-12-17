<?php

namespace App\Http\Controllers\Api\V1\Customer;

use App\Domain\Branches\Models\Branch;
use App\Domain\Branches\Models\Brand;
use App\Domain\Customers\Models\Customer;
use App\Domain\Marketing\Models\CartSnapshot;
use App\Http\Controllers\Controller;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\ValidationException;

/**
 * The customer app keeps the server copy of its cart up to date (debounced),
 * so a cart left behind can be recalled (abandoned-cart reminder).
 *
 * PUT  /api/v1/me/cart  {brand_slug, branch_id|null, items: [{product_id, quantity, option_ids}], subtotal, currency} → 204
 *      An empty `items` clears that brand's cart.
 * DELETE /api/v1/me/cart  (optional ?brand_slug=…, else every brand) → 204
 */
class CartController extends Controller
{
    public function update(Request $request): Response
    {
        $data = $request->validate([
            'brand_slug' => ['required', 'string', 'max:80'],
            'branch_id' => ['nullable', 'integer'],
            'items' => ['present', 'array', 'max:50'],
            'items.*.product_id' => ['required', 'integer', 'min:1'],
            'items.*.quantity' => ['required', 'integer', 'min:1', 'max:99'],
            'items.*.option_ids' => ['sometimes', 'array', 'max:30'],
            'items.*.option_ids.*' => ['integer', 'min:1'],
            'subtotal' => ['required', 'integer', 'min:0', 'max:100000000'],
            'currency' => ['required', 'string', 'size:3'],
        ]);

        $brand = Brand::query()->where('slug', $data['brand_slug'])->where('is_active', true)->first()
            ?? throw ValidationException::withMessages(['brand_slug' => __('validation.exists', ['attribute' => 'brand'])]);

        $branchId = isset($data['branch_id']) ? (int) $data['branch_id'] : null;
        if ($branchId !== null && ! Branch::query()->whereKey($branchId)->where('brand_id', $brand->id)->exists()) {
            throw ValidationException::withMessages(['branch_id' => __('validation.exists', ['attribute' => 'branch'])]);
        }

        $customer = $this->customer($request);
        $items = array_map(fn (array $item) => [
            'product_id' => (int) $item['product_id'],
            'quantity' => (int) $item['quantity'],
            'option_ids' => array_values(array_map('intval', (array) ($item['option_ids'] ?? []))),
        ], array_values((array) $data['items']));

        if ($items === []) {
            CartSnapshot::query()->where('customer_id', $customer->id)->where('brand_id', $brand->id)->delete();

            return response()->noContent();
        }

        $snapshot = CartSnapshot::query()->firstOrNew(['customer_id' => $customer->id, 'brand_id' => $brand->id]);
        $snapshot->fill([
            'company_id' => $brand->company_id,
            'branch_id' => $branchId,
            'items' => $items,
            'subtotal' => (int) $data['subtotal'],
            'currency' => strtoupper((string) $data['currency']),
        ]);
        // A save with nothing changed still counts as the customer touching the cart.
        $snapshot->updated_at = CarbonImmutable::now();
        $snapshot->save();

        return response()->noContent();
    }

    public function destroy(Request $request): Response
    {
        $request->validate(['brand_slug' => ['sometimes', 'string', 'max:80']]);
        $customer = $this->customer($request);

        CartSnapshot::query()
            ->where('customer_id', $customer->id)
            ->when($request->filled('brand_slug'), fn ($q) => $q->whereIn('brand_id', Brand::query()->select('id')->where('slug', (string) $request->input('brand_slug'))))
            ->delete();

        return response()->noContent();
    }

    private function customer(Request $request): Customer
    {
        /** @var User $user */
        $user = $request->user();

        return Customer::for($user);
    }
}
