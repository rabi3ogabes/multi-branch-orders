<?php

namespace Tests\Support;

use App\Domain\Branches\Models\Branch;
use App\Domain\Branches\Models\Brand;
use App\Domain\Branches\Models\Company;
use App\Domain\Customers\Models\Customer;
use App\Domain\Drivers\Enums\DriverStatus;
use App\Domain\Drivers\Models\Driver;
use App\Domain\Drivers\Models\DriverShift;
use App\Domain\Identity\Enums\Role;
use App\Domain\Menu\Models\Category;
use App\Domain\Menu\Models\Option;
use App\Domain\Menu\Models\OptionGroup;
use App\Domain\Menu\Models\Product;
use App\Domain\Orders\Models\Order;
use App\Domain\Shared\Settings\SettingLevel;
use App\Domain\Shared\Settings\SettingsService;
use App\Models\User;
use Carbon\CarbonImmutable;
use Database\Seeders\RolesSeeder;

/**
 * One brand with two branches in Riyadh and a small menu, for order tests.
 *
 *   north  24.7000, 46.7000   zone radius 6 km
 *   south  24.6700, 46.7000   ~3.3 km south, zone radius 6 km
 *   HOME   24.7050, 46.7000   ~0.6 km from north, ~3.9 km from south (both deliver)
 *   FAR    24.9000, 46.7000   nobody delivers
 *
 * Menu: burger (30.00, 10 min) with Size (choose 1) and Extras (up to 2);
 * fries (12.00, 5 min).
 */
final class OrderKit
{
    public const HOME = ['lat' => 24.7050, 'lng' => 46.7000];

    public const FAR = ['lat' => 24.9000, 'lng' => 46.7000];

    public Company $company;

    public Brand $brand;

    public Branch $north;

    public Branch $south;

    public Product $burger;

    public Product $fries;

    public OptionGroup $size;

    public OptionGroup $extras;

    /** @var array<string, Option> */
    public array $options = [];

    public User $customer;

    public User $otherCustomer;

    public User $northStaff;

    public User $southStaff;

    public static function build(): self
    {
        (new RolesSeeder)->run();
        $kit = new self;

        $kit->company = Company::factory()->create();
        $kit->brand = Brand::factory()->for($kit->company)->create(['slug' => 'burger-house']);
        $kit->north = Branch::factory()->for($kit->brand)->at(24.7000, 46.7000, 6)->create(['slug' => 'north'])->refresh();
        $kit->south = Branch::factory()->for($kit->brand)->at(24.6700, 46.7000, 6)->create(['slug' => 'south'])->refresh();

        $category = Category::factory()->for($kit->brand)->create();
        $kit->burger = Product::factory()->create(['category_id' => $category->id, 'name_en' => 'Classic Burger', 'base_price' => 3000, 'prep_minutes' => 10]);
        $kit->fries = Product::factory()->create(['category_id' => $category->id, 'name_en' => 'Fries', 'base_price' => 1200, 'prep_minutes' => 5]);

        $kit->size = OptionGroup::query()->create(['product_id' => $kit->burger->id, 'name_en' => 'Size', 'name_ar' => 'الحجم', 'min_select' => 1, 'max_select' => 1, 'sort' => 1]);
        $kit->extras = OptionGroup::query()->create(['product_id' => $kit->burger->id, 'name_en' => 'Extras', 'name_ar' => 'إضافات', 'min_select' => 0, 'max_select' => 2, 'sort' => 2]);

        foreach ([
            'regular' => [$kit->size, 'Regular', 0],
            'large' => [$kit->size, 'Large', 500],
            'cheese' => [$kit->extras, 'Cheese', 300],
            'bacon' => [$kit->extras, 'Bacon', 400],
            'egg' => [$kit->extras, 'Egg', 200],
        ] as $key => [$group, $name, $delta]) {
            $kit->options[$key] = Option::query()->create([
                'option_group_id' => $group->id, 'name_en' => $name, 'name_ar' => $name, 'price_delta' => $delta, 'is_active' => true, 'sort' => 0,
            ]);
        }

        // Re-read, as a signed-in request would load them.
        $kit->customer = User::factory()->customer()->create()->refresh();
        $kit->otherCustomer = User::factory()->customer()->create()->refresh();

        $kit->northStaff = User::factory()->staff(Role::BranchStaff, $kit->company->id)->create()->refresh();
        $kit->northStaff->branches()->attach($kit->north, ['role' => Role::BranchStaff->value]);
        $kit->southStaff = User::factory()->staff(Role::BranchStaff, $kit->company->id)->create()->refresh();
        $kit->southStaff->branches()->attach($kit->south, ['role' => Role::BranchStaff->value]);

        return $kit;
    }

    /**
     * A large burger with cheese, and two fries.
     *
     * @return list<array{product_id: int, quantity: int, option_ids: list<int>}>
     */
    public function cart(): array
    {
        return [
            ['product_id' => $this->burger->id, 'quantity' => 1, 'option_ids' => [$this->options['large']->id, $this->options['cheese']->id]],
            ['product_id' => $this->fries->id, 'quantity' => 2, 'option_ids' => []],
        ];
    }

    /** 30 + 5 + 3 = 38.00, plus 2 × 12.00 = 62.00 */
    public const CART_SUBTOTAL = 6200;

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    public function delivery(array $overrides = []): array
    {
        return [
            'brand_id' => $this->brand->id,
            'type' => 'delivery',
            ...self::HOME,
            'items' => $this->cart(),
            'payment_method' => 'cash',
            ...$overrides,
        ];
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    public function pickup(Branch $branch, array $overrides = []): array
    {
        return [
            'brand_id' => $this->brand->id,
            'type' => 'pickup',
            'branch_id' => $branch->id,
            'items' => $this->cart(),
            'payment_method' => 'cash',
            ...$overrides,
        ];
    }

    /**
     * An order written straight to the database (no checkout), for board,
     * history and report tests. Override any column, including created_at.
     *
     * @param  array<string, mixed>  $overrides
     */
    public function order(Branch $branch, array $overrides = []): Order
    {
        return Order::query()->create([
            'code' => Order::newCode(), 'company_id' => $this->company->id, 'brand_id' => $this->brand->id,
            'branch_id' => $branch->id, 'original_branch_id' => $branch->id,
            'customer_id' => Customer::for($this->customer)->id, 'type' => 'delivery', 'status' => 'delivered',
            'subtotal' => 5000, 'delivery_fee' => 0, 'total' => 5000, 'currency' => 'SAR',
            'payment_method' => 'cash', 'payment_status' => 'pending',
            'predicted_prep_min' => 12, 'quoted_eta_min' => 30,
            'idempotency_key' => uniqid('kit', true), 'request_hash' => 'x',
            ...$overrides,
        ])->refresh();
    }

    /**
     * A branch manager of $branch.
     */
    public function manager(Branch $branch): User
    {
        $user = User::factory()->staff(Role::BranchManager, $this->company->id)->create()->refresh();
        $user->branches()->attach($branch, ['role' => Role::BranchManager->value]);

        return $user;
    }

    /**
     * A driver of the kit's company, online (with an open shift) and seen
     * just now at the given point, unless overridden.
     *
     * @param  array<string, mixed>  $overrides  drivers columns
     */
    public function driver(float $lat = 24.7010, float $lng = 46.7000, array $overrides = []): Driver
    {
        $user = User::factory()->driver()->create(['company_id' => null])->refresh();
        $driver = Driver::query()->create([
            'user_id' => $user->id,
            'company_id' => $this->company->id,
            'status' => DriverStatus::Available,
            'last_lat' => $lat,
            'last_lng' => $lng,
            'last_seen_at' => CarbonImmutable::now(),
            ...$overrides,
        ])->refresh();

        if ($driver->status !== DriverStatus::Offline && $driver->current_shift_id === null) {
            $shift = DriverShift::query()->create([
                'driver_id' => $driver->id, 'company_id' => $this->company->id, 'started_at' => CarbonImmutable::now(),
            ]);
            $driver->forceFill(['current_shift_id' => $shift->id])->save();
        }

        return $driver->refresh();
    }

    /**
     * A delivery order of $branch going to ($lat, $lng), written straight to
     * the database. Defaults: ready now, cash, OTP 4821.
     *
     * @param  array<string, mixed>  $overrides
     */
    public function deliveryOrder(Branch $branch, float $lat = 24.7150, float $lng = 46.7000, array $overrides = []): Order
    {
        $now = CarbonImmutable::now();

        return $this->order($branch, [
            'status' => 'ready',
            'delivery_lat' => $lat,
            'delivery_lng' => $lng,
            'delivery_address' => ['label' => 'Home', 'street' => 'Tahlia St', 'building' => '12', 'floor' => '2', 'apartment' => null, 'directions' => 'Gate 3'],
            'delivery_otp' => '4821',
            'accepted_at' => $now->subMinutes(10),
            'ready_at' => $now,
            'ready_actual_at' => $now,
            'total' => 6400,
            ...$overrides,
        ]);
    }

    public function setting(string $key, mixed $value): void
    {
        app(SettingsService::class)->set($key, $value, SettingLevel::Brand, $this->brand->id);
    }
}
