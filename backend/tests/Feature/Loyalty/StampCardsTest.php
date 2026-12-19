<?php

use App\Domain\Branches\Models\Brand;
use App\Domain\Customers\Models\Customer;
use App\Domain\Identity\Enums\Role;
use App\Domain\Loyalty\Rewards\RewardKind;
use App\Domain\Loyalty\Stamps\Stamp;
use App\Domain\Loyalty\Stamps\StampCard;
use App\Domain\Loyalty\Stamps\StampCards;
use App\Domain\Marketing\Models\Coupon;
use App\Domain\Orders\Enums\OrderStatus;
use App\Domain\Orders\Models\Order;
use App\Domain\Orders\OrderStateMachine;
use App\Domain\Orders\Support\Actor;
use App\Filament\Resources\LoyaltyStampCards\LoyaltyStampCardResource;
use App\Filament\Resources\LoyaltyStampCards\Pages\ManageLoyaltyStampCards;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\Support\OrderKit;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->kit = OrderKit::build();
    $this->customer = Customer::for($this->kit->customer);
    $this->card = fn (array $overrides = []) => StampCard::query()->create([
        'company_id' => $this->kit->company->id,
        'brand_id' => $this->kit->brand->id,
        'product_id' => $this->kit->fries->id,
        'name_en' => 'Burger stamps', 'name_ar' => 'أختام البرجر',
        'stamps_required' => 3, 'min_subtotal' => 3000,
        'kind' => RewardKind::FreeItem, 'value' => 0, 'valid_days' => 30,
        ...$overrides,
    ]);
    // A ready order, then delivered through the state machine (as in the app).
    $this->deliver = function (array $overrides = []): Order {
        $order = $this->kit->order($this->kit->north, ['type' => 'pickup', 'status' => 'ready', 'subtotal' => 5000, 'total' => 5000, 'delivered_at' => null, ...$overrides]);
        app(OrderStateMachine::class)->transition($order, OrderStatus::Delivered, Actor::system());

        return $order->refresh();
    };
    $this->api = fn () => $this->actingAsApp($this->kit->customer, 'customer');
});

it('stamps qualifying deliveries and turns a full card into a code for the dish', function () {
    $card = ($this->card)();

    ($this->deliver)();
    ($this->deliver)(['subtotal' => 2000, 'total' => 2000]); // below the minimum: no stamp
    ($this->deliver)();

    ($this->api)()->getJson('/api/v1/me/stamps')->assertOk()
        ->assertJsonPath('data.cards.0.name', 'Burger stamps')
        ->assertJsonPath('data.cards.0.required', 3)
        ->assertJsonPath('data.cards.0.stamps', 2)
        ->assertJsonPath('data.cards.0.product.name', $this->kit->fries->name_en)
        ->assertJsonPath('data.codes', []);

    ($this->deliver)();

    $coupon = Coupon::query()->where('reason', 'stamp_card')->sole();
    expect($coupon->customer_id)->toBe($this->customer->id)
        ->and($coupon->code)->toStartWith('STAMP')
        ->and($coupon->product_ids)->toBe([$this->kit->fries->id])
        ->and($coupon->max_discount)->toBe($this->kit->fries->base_price)
        ->and($coupon->max_uses)->toBe(1);

    ($this->api)()->getJson('/api/v1/me/stamps')
        ->assertJsonPath('data.cards.0.stamps', 0)
        ->assertJsonPath('data.cards.0.filled', 1)
        ->assertJsonPath('data.codes.0.code', $coupon->code)
        ->assertJsonPath('data.codes.0.status', 'available');

    // The code takes the fries off the next order.
    ($this->api)()->postJson('/api/v1/orders/quote', $this->kit->delivery(['coupon_code' => $coupon->code]))
        ->assertOk()->assertJsonPath('data.money.discount', $this->kit->fries->base_price);
});

it('stamps once per order, skips other brands and off cards, and gives stamps back on refund', function () {
    $card = ($this->card)();
    ($this->card)(['name_en' => 'Off card', 'is_active' => false]);
    $other = ($this->card)(['name_en' => 'Other brand', 'brand_id' => null, 'company_id' => $this->kit->company->id, 'kind' => RewardKind::Amount, 'value' => 1500, 'product_id' => null, 'stamps_required' => 8]);

    $order = ($this->deliver)();
    app(StampCards::class)->stamp($order); // the same event twice

    expect(Stamp::query()->where('stamp_card_id', $card->id)->count())->toBe(1)
        ->and(Stamp::query()->where('stamp_card_id', $other->id)->count())->toBe(1)
        ->and(Stamp::query()->count())->toBe(2);

    app(OrderStateMachine::class)->transition($order, OrderStatus::Refunded, Actor::system());
    expect(Stamp::query()->count())->toBe(0);

    // A card for another brand ignores this brand's orders.
    $elsewhere = ($this->card)(['name_en' => 'Elsewhere', 'brand_id' => Brand::factory()->for($this->kit->company)->create()->id]);
    ($this->deliver)();
    expect(Stamp::query()->where('stamp_card_id', $elsewhere->id)->count())->toBe(0);
});

it('lets HQ create a stamp card and keeps it from other staff', function () {
    Filament::setCurrentPanel('admin');
    $hq = User::factory()->staff(Role::HqAdmin, $this->kit->company->id)->create()->refresh();
    $this->actingAs($hq);

    Livewire::test(ManageLoyaltyStampCards::class)
        ->callAction('create', [
            'name_en' => 'Pizza stamps', 'name_ar' => 'أختام البيتزا',
            'brand_id' => $this->kit->brand->id, 'stamps_required' => 6, 'min_subtotal' => 25,
            'kind' => RewardKind::FreeItem->value, 'product_id' => $this->kit->fries->id,
            'valid_days' => 14, 'sort' => 0, 'is_active' => true,
        ])
        ->assertHasNoActionErrors();

    expect(StampCard::query()->sole())
        ->company_id->toBe($this->kit->company->id)
        ->brand_id->toBe($this->kit->brand->id)
        ->product_id->toBe($this->kit->fries->id)
        ->stamps_required->toBe(6)
        ->kind->toBe(RewardKind::FreeItem);

    $this->actingAs(User::factory()->staff(Role::BranchManager, $this->kit->company->id)->create()->refresh());
    expect(LoyaltyStampCardResource::canViewAny())->toBeFalse();
});
