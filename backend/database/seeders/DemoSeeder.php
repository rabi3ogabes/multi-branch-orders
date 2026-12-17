<?php

namespace Database\Seeders;

use App\Domain\Branches\Enums\BranchStatus;
use App\Domain\Branches\Models\Branch;
use App\Domain\Branches\Models\BranchHourException;
use App\Domain\Branches\Models\Brand;
use App\Domain\Branches\Models\Company;
use App\Domain\Customers\Models\Customer;
use App\Domain\Drivers\Enums\DriverStatus;
use App\Domain\Drivers\Enums\Vehicle;
use App\Domain\Drivers\Models\Driver;
use App\Domain\Identity\Enums\Role;
use App\Domain\Identity\Enums\UserType;
use App\Domain\Loyalty\Enums\LedgerType;
use App\Domain\Loyalty\LoyaltyService;
use App\Domain\Loyalty\Models\LoyaltyEntry;
use App\Domain\Menu\Models\BranchProduct;
use App\Domain\Menu\Models\Category;
use App\Domain\Menu\Models\Option;
use App\Domain\Menu\Models\OptionGroup;
use App\Domain\Menu\Models\Product;
use App\Domain\Orders\Enums\ActorType;
use App\Domain\Orders\Enums\OrderStatus;
use App\Domain\Orders\Models\Order;
use App\Domain\Orders\Models\OrderEvent;
use App\Domain\Tenancy\TenantContext;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use RuntimeException;

/**
 * One company, three brands, six Riyadh branches with realistic delivery
 * zones, full bilingual menus and one demo user per role.
 * Idempotent: run it again to reset the demo data to this state.
 * Credentials: database/seeders/README.md.
 */
class DemoSeeder extends Seeder
{
    public const PASSWORD = 'Demo-Brands-2026!';

    public function run(): void
    {
        if (app()->isProduction()) {
            throw new RuntimeException('Demo data must never be seeded in production.');
        }

        app(TenantContext::class)->bypass(function (): void {
            $company = Company::updateOrCreate(['slug' => 'saffron-table'], [
                'name' => 'Saffron Table Group',
                'currency' => 'SAR',
                'timezone' => 'Asia/Riyadh',
            ]);

            $brands = [];
            foreach (DemoMenus::brands() as $sort => $data) {
                $brands[$data['slug']] = $brand = Brand::updateOrCreate(['slug' => $data['slug']], [
                    'company_id' => $company->id,
                    'name_en' => $data['name_en'],
                    'name_ar' => $data['name_ar'],
                    'tagline_en' => $data['tagline_en'],
                    'tagline_ar' => $data['tagline_ar'],
                    'colors' => $data['colors'],
                    'is_active' => true,
                    'sort' => $sort,
                ]);

                foreach ($data['branches'] as $b) {
                    $branch = Branch::updateOrCreate(['slug' => $b['slug']], [
                        'brand_id' => $brand->id,
                        'name_en' => $b['name_en'],
                        'name_ar' => $b['name_ar'],
                        'address_en' => $b['address_en'],
                        'address_ar' => $b['address_ar'],
                        'phone' => $b['phone'],
                        'lat' => $b['lat'],
                        'lng' => $b['lng'],
                        'delivery_zone' => self::zone($b['lat'], $b['lng'], $b['radius_km'], $b['seed']),
                        'timezone' => 'Asia/Riyadh',
                        'opening_hours' => $data['hours'],
                        'status' => BranchStatus::Open,
                        'busy_extra_minutes' => 15,
                        'auto_accept' => $b['auto_accept'],
                        'max_parallel_orders' => $b['capacity'],
                        'google_review_url' => 'https://search.google.com/local/writereview?placeid=demo-'.$b['slug'],
                        'is_active' => true,
                    ]);

                    // National Day (23 Sep): closed. Founding Day (22 Feb): evening only.
                    $year = CarbonImmutable::now('Asia/Riyadh')->year;
                    BranchHourException::updateOrCreate(['branch_id' => $branch->id, 'date' => ($year + 1).'-02-22'], ['is_closed' => false, 'hours' => [['17:00', '02:00']], 'note' => 'Founding Day']);
                    BranchHourException::updateOrCreate(['branch_id' => $branch->id, 'date' => $year.'-09-23'], ['is_closed' => true, 'hours' => null, 'note' => 'National Day']);
                }

                $this->seedMenu($brand, $data['menu']);
            }

            // A realistic touch: one branch has a sold-out item and its own price.
            $olaya = Branch::where('slug', 'burger-house-olaya')->sole();
            $products = Product::where('brand_id', $brands['burger-house']->id)->orderBy('id')->get();
            BranchProduct::updateOrCreate(['branch_id' => $olaya->id, 'product_id' => $products[1]->id], ['out_of_stock_until' => now()->addHours(3), 'is_available' => true]);
            BranchProduct::updateOrCreate(['branch_id' => $olaya->id, 'product_id' => $products[0]->id], ['price_override' => $products[0]->base_price - 200, 'is_available' => true]);

            $this->seedUsers($company, $brands);
            $this->seedCustomerHistory($company);
        });
    }

    /**
     * @param  array<string, list<array<string, mixed>>>  $menu
     */
    private function seedMenu(Brand $brand, array $menu): void
    {
        // Reset the brand's menu so re-running keeps it exactly as defined.
        Category::where('brand_id', $brand->id)->delete();

        $categorySort = 0;
        foreach ($menu as $categoryKey => $items) {
            [$en, $ar] = explode('|', $categoryKey);
            $category = Category::create(['brand_id' => $brand->id, 'name_en' => $en, 'name_ar' => $ar, 'sort' => $categorySort++]);

            foreach ($items as $productSort => $item) {
                $product = Product::create([
                    'category_id' => $category->id,
                    'name_en' => $item['en'],
                    'name_ar' => $item['ar'],
                    'description_en' => $item['desc_en'] ?? null,
                    'description_ar' => $item['desc_ar'] ?? null,
                    'base_price' => $item['price'],
                    'prep_minutes' => $item['prep'] ?? 10,
                    'calories' => $item['kcal'] ?? null,
                    'is_featured' => $item['featured'] ?? false,
                    'sort' => $productSort,
                ]);

                foreach ($item['groups'] ?? [] as $groupSort => $group) {
                    $optionGroup = OptionGroup::create([
                        'product_id' => $product->id,
                        'name_en' => $group['en'],
                        'name_ar' => $group['ar'],
                        'min_select' => $group['min'],
                        'max_select' => $group['max'],
                        'sort' => $groupSort,
                    ]);
                    foreach ($group['options'] as $optionSort => [$optionEn, $optionAr, $delta]) {
                        Option::create([
                            'option_group_id' => $optionGroup->id,
                            'name_en' => $optionEn,
                            'name_ar' => $optionAr,
                            'price_delta' => $delta,
                            'is_default' => $optionSort === 0 && $group['min'] > 0,
                            'sort' => $optionSort,
                        ]);
                    }
                }
            }
        }
    }

    /**
     * @param  array<string, Brand>  $brands
     */
    private function seedUsers(Company $company, array $brands): void
    {
        $olaya = Branch::where('slug', 'burger-house-olaya')->sole();

        // Demo drivers start offline a few streets from Olaya; going online in
        // the driver app opens their shift.
        $drivers = [
            '+966500000005' => ['lat' => 24.6981, 'lng' => 46.6874, 'vehicle' => Vehicle::Motorbike, 'rating' => 4.9],
            '+966500000006' => ['lat' => 24.6915, 'lng' => 46.6830, 'vehicle' => Vehicle::Car, 'rating' => 4.7],
        ];

        $people = [
            ['+966500000001', 'Nora Al-Harbi', 'hq@demo.test', Role::HqAdmin],
            ['+966500000002', 'Khalid Al-Otaibi', 'burger.manager@demo.test', Role::BrandManager],
            ['+966500000003', 'Faisal Al-Qahtani', 'olaya.manager@demo.test', Role::BranchManager],
            ['+966500000004', 'Huda Al-Shehri', null, Role::BranchStaff],
            ['+966500000005', 'Yousef Al-Dosari', null, Role::Driver],
            ['+966500000006', 'Majed Al-Ghamdi', null, Role::Driver],
            ['+966500000007', 'Sara Al-Mutairi', null, Role::Customer],
        ];

        foreach ($people as [$phone, $name, $email, $role]) {
            $user = User::updateOrCreate(['phone' => $phone], [
                'name' => $name,
                'email' => $email,
                'password' => $email !== null ? self::PASSWORD : null,
                'type' => match ($role) {
                    Role::Driver => UserType::Driver,
                    Role::Customer => UserType::Customer,
                    default => UserType::Staff,
                },
                'company_id' => in_array($role, [Role::Driver, Role::Customer], true) ? null : $company->id,
                'locale' => 'ar',
                'is_active' => true,
                'phone_verified_at' => now(),
            ]);
            $user->syncRoles([$role->value]);

            match ($role) {
                Role::BrandManager => $user->managedBrands()->sync([$brands['burger-house']->id]),
                Role::BranchManager, Role::BranchStaff => $user->branches()->sync([$olaya->id => ['role' => $role->value]]),
                default => null,
            };

            if (isset($drivers[$phone])) {
                $start = $drivers[$phone];
                Driver::withoutGlobalScopes()->updateOrCreate(['user_id' => $user->id], [
                    'company_id' => $company->id,
                    'vehicle' => $start['vehicle'],
                    'status' => DriverStatus::Offline,
                    'rating' => $start['rating'],
                    'cash_limit' => 50000,
                    'last_lat' => $start['lat'],
                    'last_lng' => $start['lng'],
                    'current_shift_id' => null,
                    'active' => true,
                ]);
            }
        }
    }

    /**
     * The demo customer's past: one delivered Burger House order (with its
     * tracking link, ready to rate) and a points balance of 1,240 with its
     * ledger, so the customer app's wallet, orders and tracking have data.
     */
    private function seedCustomerHistory(Company $company): void
    {
        $sara = User::where('phone', '+966500000007')->sole();
        $customer = Customer::for($sara);
        $customer->forceFill(['company_id' => $company->id])->save();

        $olaya = Branch::where('slug', 'burger-house-olaya')->sole();
        $driver = User::where('phone', '+966500000005')->sole();
        $products = Product::where('brand_id', $olaya->brand_id)->orderBy('id')->take(2)->get();
        $lines = [[$products[0], 2], [$products[1], 1]];
        $subtotal = array_sum(array_map(fn (array $l) => $l[0]->base_price * $l[1], $lines));

        $deliveredAt = CarbonImmutable::now()->subDay()->setTime(13, 40);
        $placedAt = $deliveredAt->subMinutes(38);

        $order = Order::withoutGlobalScopes()->firstOrNew(['customer_id' => $customer->id, 'idempotency_key' => 'demo-delivered-1']);
        $order->fill([
            'code' => $order->code ?? 'BH7K2Q',
            'tracking_token' => $order->tracking_token ?? Order::newTrackingToken(),
            'company_id' => $company->id,
            'brand_id' => $olaya->brand_id,
            'branch_id' => $olaya->id,
            'original_branch_id' => $olaya->id,
            'driver_id' => $driver->id,
            'channel' => 'app',
            'type' => 'delivery',
            'status' => OrderStatus::Delivered,
            'subtotal' => $subtotal,
            'delivery_fee' => 700,
            'discount' => 0,
            'total' => $subtotal + 700,
            'currency' => 'SAR',
            'payment_method' => 'cash',
            'payment_status' => 'paid',
            'delivery_lat' => 24.7005,
            'delivery_lng' => 46.6801,
            'delivery_address' => ['label' => 'Home', 'street' => 'Al Urubah Rd', 'building' => '14', 'floor' => '2', 'apartment' => '5', 'directions' => 'Blue gate'],
            'distance_km' => 1.4,
            'delivery_otp' => '4821',
            'cash_collected' => $subtotal + 700,
            'proof_method' => 'otp',
            'predicted_prep_min' => 14,
            'actual_prep_min' => 15,
            'quoted_eta_min' => 30,
            'pending_since' => $placedAt,
            'accepted_at' => $placedAt->addMinute(),
            'ready_at' => $placedAt->addMinutes(15),
            'ready_actual_at' => $placedAt->addMinutes(16),
            'promised_at' => $placedAt->addMinutes(31),
            'arrived_at' => $deliveredAt->subMinute(),
            'delivered_at' => $deliveredAt,
            'request_hash' => hash('sha256', 'demo-delivered-1'),
        ]);
        $order->created_at = $placedAt;
        $order->save();

        $order->items()->delete();
        foreach ($lines as [$product, $quantity]) {
            $order->items()->create([
                'product_id' => $product->id,
                'name_en' => $product->name_en,
                'name_ar' => $product->name_ar,
                'unit_price' => $product->base_price,
                'options_total' => 0,
                'quantity' => $quantity,
                'line_total' => $product->base_price * $quantity,
                'prep_minutes' => $product->prep_minutes,
            ]);
        }

        $order->events()->delete();
        $steps = [
            [null, OrderStatus::Placed, 0, ActorType::Customer, $sara->id],
            [OrderStatus::Placed, OrderStatus::Accepted, 1, ActorType::System, null],
            [OrderStatus::Accepted, OrderStatus::Preparing, 2, ActorType::System, null],
            [OrderStatus::Preparing, OrderStatus::Ready, 16, ActorType::System, null],
            [OrderStatus::Ready, OrderStatus::DriverAssigned, 17, ActorType::System, null],
            [OrderStatus::DriverAssigned, OrderStatus::DriverAtBranch, 20, ActorType::System, null],
            [OrderStatus::DriverAtBranch, OrderStatus::PickedUp, 22, ActorType::System, null],
            [OrderStatus::PickedUp, OrderStatus::OnTheWay, 22, ActorType::System, null],
            [OrderStatus::OnTheWay, OrderStatus::Arrived, 37, ActorType::System, null],
            [OrderStatus::Arrived, OrderStatus::Delivered, 38, ActorType::System, null],
        ];
        foreach ($steps as [$from, $to, $minute, $actor, $actorId]) {
            OrderEvent::query()->create([
                'order_id' => $order->id, 'type' => 'status', 'from_status' => $from?->value, 'to_status' => $to->value,
                'actor_type' => $actor, 'actor_id' => $actorId, 'created_at' => $placedAt->addMinutes($minute),
            ]);
        }

        // Points: a starter balance and what the order earned (1 per SAR).
        LoyaltyEntry::query()->where('customer_id', $customer->id)->delete();
        $customer->forceFill(['points' => 0, 'orders_count' => Order::withoutGlobalScopes()->where('customer_id', $customer->id)->count(), 'last_order_at' => $placedAt])->save();
        $earned = intdiv($subtotal, 100);
        $loyalty = app(LoyaltyService::class);
        $loyalty->append($customer->refresh(), $company->id, null, LedgerType::Adjustment, 1240 - $earned, 'Demo starter points');
        $loyalty->append($customer->refresh(), $company->id, $order->id, LedgerType::Earn, $earned, null);
    }

    /**
     * An irregular, natural-looking zone (roads and districts are never
     * circles), deterministic per branch.
     *
     * @return array{type: string, coordinates: list<list<array{0: float, 1: float}>>}
     */
    public static function zone(float $lat, float $lng, float $radiusKm, int $seed, int $corners = 18): array
    {
        $points = [];
        for ($i = 0; $i < $corners; $i++) {
            $angle = 2 * M_PI * $i / $corners;
            $wobble = 1 + 0.16 * sin(3 * $angle + $seed) + 0.08 * cos(5 * $angle + 2 * $seed);
            $r = $radiusKm * $wobble;
            $points[] = [
                round($lng + ($r / (111.320 * cos(deg2rad($lat)))) * cos($angle), 6),
                round($lat + ($r / 110.574) * sin($angle), 6),
            ];
        }
        $points[] = $points[0];

        return ['type' => 'Polygon', 'coordinates' => [$points]];
    }
}
