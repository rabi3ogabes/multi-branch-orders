<?php

namespace Database\Seeders;

use App\Domain\Branches\Enums\BranchStatus;
use App\Domain\Branches\Models\Branch;
use App\Domain\Branches\Models\BranchHourException;
use App\Domain\Branches\Models\Brand;
use App\Domain\Branches\Models\Company;
use App\Domain\Branding\AppTheme;
use App\Domain\Customers\Models\Customer;
use App\Domain\Customers\Models\Vehicle as CustomerVehicle;
use App\Domain\Drivers\Enums\DriverStatus;
use App\Domain\Drivers\Enums\Vehicle;
use App\Domain\Drivers\Models\Driver;
use App\Domain\Identity\Enums\Role;
use App\Domain\Identity\Enums\UserType;
use App\Domain\Loyalty\Badges\Badge;
use App\Domain\Loyalty\Badges\BadgeRule;
use App\Domain\Loyalty\Enums\LedgerType;
use App\Domain\Loyalty\LoyaltyService;
use App\Domain\Loyalty\Models\LoyaltyEntry;
use App\Domain\Loyalty\Rewards\LoyaltyReward;
use App\Domain\Loyalty\Rewards\RewardKind;
use App\Domain\Loyalty\Stamps\StampCard;
use App\Domain\Marketing\Models\Coupon;
use App\Domain\Menu\Models\BranchProduct;
use App\Domain\Menu\Models\Category;
use App\Domain\Menu\Models\Option;
use App\Domain\Menu\Models\OptionGroup;
use App\Domain\Menu\Models\Product;
use App\Domain\Orders\Enums\ActorType;
use App\Domain\Orders\Enums\CouponType;
use App\Domain\Orders\Enums\OrderStatus;
use App\Domain\Orders\Models\Order;
use App\Domain\Orders\Models\OrderEvent;
use App\Domain\Tenancy\TenantContext;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use RuntimeException;

/**
 * One company, three brands, six Doha and Lusail branches with realistic delivery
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
                'currency' => 'QAR',
                'timezone' => 'Asia/Qatar',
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
                        'timezone' => 'Asia/Qatar',
                        'opening_hours' => $data['hours'],
                        'status' => BranchStatus::Open,
                        'busy_extra_minutes' => 15,
                        'auto_accept' => $b['auto_accept'],
                        'max_parallel_orders' => $b['capacity'],
                        'google_review_url' => 'https://search.google.com/local/writereview?placeid=demo-'.$b['slug'],
                        'is_active' => true,
                    ]);

                    // Qatar National Day (18 Dec): open late for the celebrations.
                    // National Sport Day (second Tuesday of February): evening only.
                    $now = CarbonImmutable::now('Asia/Qatar');
                    $nationalDay = $now->setDate($now->year, 12, 18);
                    $nationalDay = $nationalDay->isBefore($now->startOfDay()) ? $nationalDay->addYear() : $nationalDay;
                    $sportDay = CarbonImmutable::parse('second tuesday of february '.($now->year + 1), 'Asia/Qatar');
                    BranchHourException::updateOrCreate(['branch_id' => $branch->id, 'date' => $sportDay->toDateString()], ['is_closed' => false, 'hours' => [['17:00', '02:00']], 'note' => 'National Sport Day']);
                    BranchHourException::updateOrCreate(['branch_id' => $branch->id, 'date' => $nationalDay->toDateString()], ['is_closed' => false, 'hours' => [['12:00', '02:00']], 'note' => 'Qatar National Day: open late']);
                }

                $this->seedMenu($brand, $data['menu']);
            }

            // A realistic touch: one branch has a sold-out item and its own price.
            $westBay = Branch::where('slug', 'burger-house-west-bay')->sole();
            $products = Product::where('brand_id', $brands['burger-house']->id)->orderBy('id')->get();
            BranchProduct::updateOrCreate(['branch_id' => $westBay->id, 'product_id' => $products[1]->id], ['out_of_stock_until' => now()->addHours(3), 'is_available' => true]);
            BranchProduct::updateOrCreate(['branch_id' => $westBay->id, 'product_id' => $products[0]->id], ['price_override' => $products[0]->base_price - 200, 'is_available' => true]);

            $this->seedUsers($company, $brands);
            $this->seedCustomerHistory($company);
            $this->seedOffers($company, $brands);
            $this->seedRewards($company, $brands);
            $this->seedStampCards($company, $brands);
            $this->seedBadges($company, $brands);
            $this->seedDriveThru();
            AppTheme::planYear();
            $this->call(DemoPhotos::class);
            $this->call(DemoBuilder::class);
            $this->callWith(DemoBranchManagers::class, ['resetPasswords' => true]);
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
        $westBay = Branch::where('slug', 'burger-house-west-bay')->sole();

        // Demo drivers start offline a few streets from West Bay; going online in
        // the driver app opens their shift.
        $drivers = [
            '+97455000005' => ['lat' => 25.3240, 'lng' => 51.5305, 'vehicle' => Vehicle::Motorbike, 'rating' => 4.9],
            '+97455000006' => ['lat' => 25.3185, 'lng' => 51.5245, 'vehicle' => Vehicle::Car, 'rating' => 4.7],
        ];

        $people = [
            ['+97455000001', 'Noora Al-Kuwari', 'hq@demo.test', Role::HqAdmin],
            ['+97455000002', 'Khalid Al-Marri', 'burger.manager@demo.test', Role::BrandManager],
            ['+97455000003', 'Faisal Al-Sulaiti', 'westbay.manager@demo.test', Role::BranchManager],
            ['+97455000004', 'Hessa Al-Mannai', null, Role::BranchStaff],
            ['+97455000005', 'Yousef Al-Naimi', null, Role::Driver],
            ['+97455000006', 'Majed Al-Mohannadi', null, Role::Driver],
            ['+97455000007', 'Sara Al-Emadi', null, Role::Customer],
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
                Role::BranchManager, Role::BranchStaff => $user->branches()->sync([$westBay->id => ['role' => $role->value]]),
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
        $sara = User::where('phone', '+97455000007')->sole();
        $customer = Customer::for($sara);
        $customer->forceFill(['company_id' => $company->id])->save();

        $westBay = Branch::where('slug', 'burger-house-west-bay')->sole();
        $driver = User::where('phone', '+97455000005')->sole();
        $products = Product::where('brand_id', $westBay->brand_id)->orderBy('id')->take(2)->get();
        $lines = [[$products[0], 2], [$products[1], 1]];
        $subtotal = array_sum(array_map(fn (array $l) => $l[0]->base_price * $l[1], $lines));

        $deliveredAt = CarbonImmutable::now()->subDay()->setTime(13, 40);
        $placedAt = $deliveredAt->subMinutes(38);

        $order = Order::withoutGlobalScopes()->firstOrNew(['customer_id' => $customer->id, 'idempotency_key' => 'demo-delivered-1']);
        $order->fill([
            'code' => $order->code ?? 'BH7K2Q',
            'tracking_token' => $order->tracking_token ?? Order::newTrackingToken(),
            'company_id' => $company->id,
            'brand_id' => $westBay->brand_id,
            'branch_id' => $westBay->id,
            'original_branch_id' => $westBay->id,
            'driver_id' => $driver->id,
            'channel' => 'app',
            'type' => 'delivery',
            'status' => OrderStatus::Delivered,
            'subtotal' => $subtotal,
            'delivery_fee' => 700,
            'discount' => 0,
            'total' => $subtotal + 700,
            'currency' => 'QAR',
            'payment_method' => 'cash',
            'payment_status' => 'paid',
            'delivery_lat' => 25.3262,
            'delivery_lng' => 51.5318,
            'delivery_address' => ['label' => 'Home', 'street' => 'Majlis Al Taawon St', 'building' => '14', 'floor' => '2', 'apartment' => '5', 'directions' => 'Blue gate'],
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

        // Points: a starter balance and what the order earned (1 per QAR).
        LoyaltyEntry::query()->where('customer_id', $customer->id)->delete();
        $customer->forceFill(['points' => 0, 'orders_count' => Order::withoutGlobalScopes()->where('customer_id', $customer->id)->count(), 'last_order_at' => $placedAt])->save();
        $earned = intdiv($subtotal, 100);
        $loyalty = app(LoyaltyService::class);
        $loyalty->append($customer->refresh(), $company->id, null, LedgerType::Adjustment, 1240 - $earned, 'Demo starter points');
        $loyalty->append($customer->refresh(), $company->id, $order->id, LedgerType::Earn, $earned, null);
    }

    /**
     * The offers on the store's home: shown with their codes in the apps and
     * on the website, and ready to use at checkout.
     *
     * @param  array<string, Brand>  $brands
     */
    private function seedOffers(Company $company, array $brands): void
    {
        $offers = [
            ['code' => 'WELCOME20', 'brand' => null, 'type' => CouponType::Percent, 'value' => 20, 'max_discount' => 2500, 'min_subtotal' => 3000, 'first' => true,
                'en' => '20% off your first order', 'ar' => 'خصم 20٪ على طلبك الأول'],
            ['code' => 'ROMAFREE', 'brand' => 'pizza-roma', 'type' => CouponType::FreeDelivery, 'value' => 0, 'max_discount' => null, 'min_subtotal' => 4000, 'first' => false,
                'en' => 'Free delivery on Pizza Roma', 'ar' => 'توصيل مجاني من بيتزا روما'],
            ['code' => 'KUMO2FOR1', 'brand' => 'sushi-kumo', 'type' => CouponType::Bogo, 'value' => 0, 'max_discount' => 4500, 'min_subtotal' => 0, 'first' => false,
                'en' => 'Buy one, get one free at Sushi Kumo', 'ar' => 'اشترِ واحدًا واحصل على الثاني مجانًا من سوشي كومو'],
        ];

        foreach ($offers as $offer) {
            Coupon::updateOrCreate(['code' => $offer['code']], [
                'company_id' => $company->id,
                'brand_id' => $offer['brand'] === null ? null : $brands[$offer['brand']]->id,
                'branch_id' => null,
                'customer_id' => null,
                'type' => $offer['type'],
                'value' => $offer['value'],
                'max_discount' => $offer['max_discount'],
                'min_subtotal' => $offer['min_subtotal'],
                'max_uses' => null,
                'max_uses_per_customer' => $offer['first'] ? 1 : 5,
                'first_order_only' => $offer['first'],
                'reason' => 'campaign',
                'starts_at' => null,
                'expires_at' => CarbonImmutable::now()->addMonths(3)->endOfDay(),
                'is_active' => true,
                'is_featured' => true,
                'headline_en' => $offer['en'],
                'headline_ar' => $offer['ar'],
            ]);
        }
    }

    /**
     * The rewards wallet's starter list: a small, a medium and a big treat,
     * so the demo balance of 1,240 can claim two and aim for the third.
     *
     * @param  array<string, Brand>  $brands
     */
    private function seedRewards(Company $company, array $brands): void
    {
        $fries = Product::withoutGlobalScopes()->where('brand_id', $brands['burger-house']->id)->orderBy('base_price')->first();
        $rewards = [
            ['name_en' => 'Free delivery', 'name_ar' => 'توصيل مجاني', 'kind' => RewardKind::FreeDelivery, 'points' => 300, 'value' => 0,
                'description_en' => 'On any brand, any order', 'description_ar' => 'من أي علامة، على أي طلب', 'sort' => 1],
            ['name_en' => 'QAR 10 off', 'name_ar' => 'خصم 10 ريال', 'kind' => RewardKind::Amount, 'points' => 800, 'value' => 1000,
                'description_en' => 'On orders from QAR 40', 'description_ar' => 'على الطلبات من 40 ريال', 'min_subtotal' => 4000, 'sort' => 2],
            ['name_en' => 'A free '.($fries->name_en ?? 'side'), 'name_ar' => ($fries->name_ar ?? 'طبق جانبي').' مجانًا', 'kind' => RewardKind::FreeItem,
                'points' => 600, 'value' => 0, 'product_id' => $fries?->id, 'description_en' => 'At Burger House', 'description_ar' => 'من برجر هاوس', 'sort' => 3],
            ['name_en' => '25% off a feast', 'name_ar' => 'خصم 25٪ على وليمة', 'kind' => RewardKind::Percent, 'points' => 2500, 'value' => 25,
                'max_discount' => 5000, 'min_subtotal' => 10000, 'description_en' => 'Up to QAR 50, on orders from QAR 100', 'description_ar' => 'حتى 50 ريال، على الطلبات من 100 ريال', 'sort' => 4],
        ];

        foreach ($rewards as $reward) {
            if ($reward['kind'] === RewardKind::FreeItem && $reward['product_id'] === null) {
                continue;
            }
            LoyaltyReward::query()->updateOrCreate(
                ['company_id' => $company->id, 'name_en' => $reward['name_en']],
                [...$reward, 'valid_days' => 30, 'is_active' => true],
            );
        }
    }

    /**
     * Two stamp cards: fries at Burger House after five orders, and QAR 15
     * off after eight orders from any brand.
     *
     * @param  array<string, Brand>  $brands
     */
    private function seedStampCards(Company $company, array $brands): void
    {
        $burger = $brands['burger-house'] ?? null;
        $fries = $burger === null ? null : Product::withoutGlobalScopes()->where('brand_id', $burger->id)
            ->whereRaw('lower(name_en) like ?', ['%fries%'])->orderBy('base_price')->first();
        if ($burger !== null && $fries !== null) {
            StampCard::query()->updateOrCreate(
                ['company_id' => $company->id, 'name_en' => 'Burger House stamps'],
                ['name_ar' => 'أختام برجر هاوس', 'brand_id' => $burger->id, 'product_id' => $fries->id,
                    'description_en' => 'Five orders from QAR 30, then the fries are on us',
                    'description_ar' => 'خمسة طلبات من 30 ريال، ثم البطاطس علينا',
                    'stamps_required' => 5, 'min_subtotal' => 3000, 'kind' => RewardKind::FreeItem, 'value' => 0,
                    'valid_days' => 30, 'is_active' => true, 'sort' => 1],
            );
        }
        StampCard::query()->updateOrCreate(
            ['company_id' => $company->id, 'name_en' => 'Sufra regulars'],
            ['name_ar' => 'زبائن سفرة الدائمون', 'brand_id' => null, 'product_id' => null,
                'description_en' => 'Eight orders from any of our kitchens, then QAR 15 off',
                'description_ar' => 'ثمانية طلبات من أي من مطابخنا، ثم خصم 15 ريال',
                'stamps_required' => 8, 'min_subtotal' => 2500, 'kind' => RewardKind::Amount, 'value' => 1500,
                'valid_days' => 30, 'is_active' => true, 'sort' => 2],
        );
    }

    /**
     * Drive-thru at three branches (West Bay and Al Sadd with two lanes,
     * Lusail with one), and a saved car for the demo customer.
     */
    private function seedDriveThru(): void
    {
        $lanes = [
            'burger-house-west-bay' => [['en' => 'Lane 1', 'ar' => 'المسار 1'], ['en' => 'Lane 2', 'ar' => 'المسار 2']],
            'burger-house-lusail' => [['en' => 'Lane 1', 'ar' => 'المسار 1']],
            'pizza-roma-al-sadd' => [['en' => 'Window', 'ar' => 'النافذة'], ['en' => 'Curbside', 'ar' => 'الرصيف']],
        ];
        foreach ($lanes as $slug => $names) {
            Branch::where('slug', $slug)->first()?->update(['drive_thru' => true, 'drive_thru_lanes' => $names]);
        }

        $sara = Customer::for(User::where('phone', '+97455000007')->sole());
        CustomerVehicle::updateOrCreate(['customer_id' => $sara->id, 'plate' => '123456'], ['color' => 'White', 'make' => 'Land Cruiser', 'is_default' => true]);
    }

    /**
     * Six badges, from an easy first one to a few worth aiming for.
     *
     * @param  array<string, Brand>  $brands
     */
    private function seedBadges(Company $company, array $brands): void
    {
        $burger = $brands['burger-house'] ?? null;
        $badges = [
            ['name_en' => 'First bite', 'name_ar' => 'أول لقمة', 'icon' => 'restaurant', 'rule' => BadgeRule::Orders, 'threshold' => 1, 'bonus_points' => 50,
                'description_en' => 'Your first order, delivered', 'description_ar' => 'أول طلب لك وصلك'],
            ['name_en' => 'Regular', 'name_ar' => 'زبون دائم', 'icon' => 'local_fire_department', 'rule' => BadgeRule::Orders, 'threshold' => 10, 'bonus_points' => 200,
                'description_en' => 'Ten orders and counting', 'description_ar' => 'عشرة طلبات وما زلت مستمرًا'],
            ['name_en' => 'Explorer', 'name_ar' => 'مستكشف', 'icon' => 'explore', 'rule' => BadgeRule::BrandsTried, 'threshold' => 3, 'bonus_points' => 150,
                'description_en' => 'Tried three of our kitchens', 'description_ar' => 'جرّبت ثلاثة من مطابخنا'],
            ['name_en' => 'Night owl', 'name_ar' => 'سهران', 'icon' => 'nightlight', 'rule' => BadgeRule::LateNight, 'threshold' => 3, 'bonus_points' => 100,
                'description_en' => 'Three orders after 10 pm', 'description_ar' => 'ثلاثة طلبات بعد العاشرة مساءً'],
            ['name_en' => 'Big appetite', 'name_ar' => 'شهية كبيرة', 'icon' => 'workspace_premium', 'rule' => BadgeRule::Spend, 'threshold' => 100000, 'bonus_points' => 300,
                'description_en' => 'QAR 1,000 of good food', 'description_ar' => 'ما قيمته 1,000 ريال من الطعام الطيب'],
        ];
        if ($burger !== null) {
            array_splice($badges, 3, 0, [[
                'name_en' => 'Burger buff', 'name_ar' => 'عاشق البرجر', 'icon' => 'lunch_dining', 'rule' => BadgeRule::Orders, 'threshold' => 5, 'bonus_points' => 100,
                'brand_id' => $burger->id, 'description_en' => 'Five orders from Burger House', 'description_ar' => 'خمسة طلبات من برجر هاوس',
            ]]);
        }
        foreach ($badges as $i => $badge) {
            Badge::query()->updateOrCreate(
                ['company_id' => $company->id, 'name_en' => $badge['name_en']],
                ['brand_id' => null, ...$badge, 'is_active' => true, 'sort' => $i + 1],
            );
        }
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
