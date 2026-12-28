<?php

use App\Domain\Branches\Support\OpeningHours;
use App\Domain\Menu\BranchMenus;
use App\Domain\Menu\Events\MenuStockChanged;
use App\Domain\Menu\Models\BranchOption;
use App\Domain\Menu\Models\BranchProduct;
use App\Domain\Menu\Models\Option;
use App\Domain\Menu\Models\Product;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Tests\Support\OrderKit;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->kit = OrderKit::build();
    // 12:00 in Riyadh; the branch opens 10:00–22:00 every day.
    $this->travelTo(CarbonImmutable::parse('2026-12-16 09:00:00', 'UTC'));
    $this->kit->north->forceFill(['opening_hours' => array_fill_keys(OpeningHours::DAYS, [['10:00', '22:00']])])->save();
    $this->url = "/api/v1/branches/{$this->kit->north->id}/stock";
    $this->toggle = fn (array $body) => $this->actingAsApp($this->kit->northStaff, 'restaurant')->postJson($this->url, $body);
    $this->menuProduct = function (int $productId): ?array {
        $products = collect($this->getJson("/api/v1/branches/{$this->kit->north->id}/menu")->assertOk()->json('data.categories'))
            ->flatMap(fn (array $c) => $c['products']);

        return $products->firstWhere('id', $productId);
    };
    $this->quote = fn () => $this->postJson('/api/v1/orders/quote', $this->kit->pickup($this->kit->north));
});

it('lists the branch menu with availability', function () {
    BranchOption::query()->create([
        'branch_id' => $this->kit->north->id, 'option_id' => $this->kit->options['cheese']->id,
        'out_of_stock_until' => CarbonImmutable::parse('2026-12-17 07:00:00', 'UTC'),
    ]);

    $response = $this->actingAsApp($this->kit->northStaff, 'restaurant')->getJson($this->url)->assertOk();

    $burger = collect($response->json('data.categories.0.products'))->firstWhere('id', $this->kit->burger->id);
    expect($burger)->toMatchArray(['name' => 'Classic Burger', 'image_url' => null, 'is_available' => true, 'out_of_stock_until' => null])
        ->and($burger['option_groups'][1]['name'])->toBe('Extras');

    $cheese = collect($burger['option_groups'][1]['options'])->firstWhere('id', $this->kit->options['cheese']->id);
    expect($cheese)->toBe([
        'id' => $this->kit->options['cheese']->id, 'name' => 'Cheese',
        'is_available' => false, 'out_of_stock_until' => '2026-12-17T07:00:00Z',
    ]);
});

it('leaves out products HQ doesn’t sell at this branch', function () {
    BranchProduct::query()->create(['branch_id' => $this->kit->north->id, 'product_id' => $this->kit->fries->id, 'is_available' => false]);

    $ids = collect($this->actingAsApp($this->kit->northStaff, 'restaurant')->getJson($this->url)->json('data.categories.0.products'))->pluck('id');
    expect($ids->all())->toBe([$this->kit->burger->id]);

    ($this->toggle)(['type' => 'product', 'id' => $this->kit->fries->id, 'available' => true])
        ->assertUnprocessable()->assertJsonValidationErrors('id');
    expect(BranchProduct::query()->where('product_id', $this->kit->fries->id)->value('is_available'))->toBeFalse();
});

it('marks a product sold out with no end; the menu and quotes follow at once', function () {
    // Warm the menu cache first: the toggle must bust it.
    expect(($this->menuProduct)($this->kit->burger->id)['is_available'])->toBeTrue();
    ($this->quote)()->assertOk();

    ($this->toggle)(['type' => 'product', 'id' => $this->kit->burger->id, 'available' => false, 'until' => 'manual'])
        ->assertOk()
        ->assertExactJson(['data' => ['type' => 'product', 'id' => $this->kit->burger->id, 'is_available' => false, 'out_of_stock_until' => null]]);

    expect(($this->menuProduct)($this->kit->burger->id))->toMatchArray(['is_available' => false, 'available_again_at' => null]);
    ($this->quote)()->assertUnprocessable()->assertJsonPath('reason', 'items');

    // Days later it is still sold out, until someone switches it back on.
    $this->travel(3)->days();
    ($this->quote)()->assertUnprocessable();

    ($this->toggle)(['type' => 'product', 'id' => $this->kit->burger->id, 'available' => true])
        ->assertOk()->assertJsonPath('data.is_available', true);
    expect(($this->menuProduct)($this->kit->burger->id)['is_available'])->toBeTrue();
    ($this->quote)()->assertOk();
});

it('restocks on its own at the next day’s opening', function () {
    ($this->toggle)(['type' => 'product', 'id' => $this->kit->burger->id, 'available' => false, 'until' => 'tomorrow'])
        ->assertOk()
        ->assertJsonPath('data.is_available', false)
        ->assertJsonPath('data.out_of_stock_until', '2026-12-17T07:00:00Z');

    expect(($this->menuProduct)($this->kit->burger->id))
        ->toMatchArray(['is_available' => false, 'available_again_at' => '2026-12-17T07:00:00Z']);
    ($this->quote)()->assertUnprocessable()->assertJsonPath('reason', 'items');

    $this->travelTo(CarbonImmutable::parse('2026-12-17 07:00:01', 'UTC'));

    expect(($this->menuProduct)($this->kit->burger->id)['is_available'])->toBeTrue();
    ($this->quote)()->assertOk();
    $this->actingAsApp($this->kit->northStaff, 'restaurant')->getJson($this->url)
        ->assertJsonPath('data.categories.0.products.0.is_available', true)
        ->assertJsonPath('data.categories.0.products.0.out_of_stock_until', null);
});

it('marks an option sold out; carts with it can’t be quoted here', function () {
    ($this->toggle)(['type' => 'option', 'id' => $this->kit->options['cheese']->id, 'available' => false])
        ->assertOk()
        ->assertJsonPath('data.type', 'option')
        ->assertJsonPath('data.is_available', false);

    $option = collect(($this->menuProduct)($this->kit->burger->id)['option_groups'][1]['options'])
        ->firstWhere('id', $this->kit->options['cheese']->id);
    expect($option['is_available'])->toBeFalse();
    ($this->quote)()->assertUnprocessable()->assertJsonPath('reason', 'items');
});

it('broadcasts menu.stock_changed on the branch channel', function () {
    Event::fake([MenuStockChanged::class]);

    ($this->toggle)(['type' => 'product', 'id' => $this->kit->fries->id, 'available' => false, 'until' => 'tomorrow'])->assertOk();

    Event::assertDispatched(MenuStockChanged::class, function (MenuStockChanged $event) {
        return $event->broadcastAs() === 'menu.stock_changed'
            && $event->broadcastOn()[0]->name === 'private-branch.'.$this->kit->north->id
            && $event->broadcastWith() === [
                'type' => 'product', 'id' => $this->kit->fries->id, 'available' => false,
                'out_of_stock_until' => '2026-12-17T07:00:00Z',
            ];
    });
});

it('only toggles items on the branch’s own menu', function () {
    $otherBrandProduct = Product::factory()->create();

    ($this->toggle)(['type' => 'product', 'id' => $otherBrandProduct->id, 'available' => false])
        ->assertUnprocessable()->assertJsonPath('errors.id.0', 'This item isn’t on this branch’s menu.');
    ($this->toggle)(['type' => 'option', 'id' => 999999, 'available' => false])
        ->assertUnprocessable()->assertJsonValidationErrors('id');
});

it('lists only the menu the branch serves once one branch has its own', function () {
    app(BranchMenus::class)->separate($this->kit->north);
    $own = Product::withoutGlobalScopes()->where('branch_id', $this->kit->north->id)->where('name_en', 'Fries')->sole();
    $dishes = fn ($staff, $branch) => collect($this->actingAsApp($staff, 'restaurant')->getJson("/api/v1/branches/{$branch->id}/stock")->assertOk()->json('data.categories'))
        ->flatMap(fn (array $c) => array_column($c['products'], 'id'))->sort()->values()->all();

    // North: its own copies. South: still the shared dishes, not north's copies.
    expect($dishes($this->kit->northStaff, $this->kit->north))->toContain($own->id)->not->toContain($this->kit->fries->id)->toHaveCount(2)
        ->and($dishes($this->kit->southStaff, $this->kit->south))->toEqualCanonicalizing([$this->kit->burger->id, $this->kit->fries->id]);

    // Marking the copy it serves works, and customers see it.
    ($this->toggle)(['type' => 'product', 'id' => $own->id, 'available' => false])->assertOk();
    expect(($this->menuProduct)($own->id)['is_available'])->toBeFalse();
});

it('refuses to mark a dish or a choice from a menu the branch doesn’t serve', function () {
    app(BranchMenus::class)->separate($this->kit->north);
    $ownCheese = Option::query()->where('name_en', 'Cheese')
        ->whereHas('group.product', fn ($q) => $q->withoutGlobalScopes()->where('branch_id', $this->kit->north->id))->sole();

    foreach ([['product', $this->kit->fries->id], ['option', $this->kit->options['cheese']->id]] as [$type, $id]) {
        ($this->toggle)(['type' => $type, 'id' => $id, 'available' => false])
            ->assertUnprocessable()->assertJsonPath('errors.id.0', 'This item isn’t on this branch’s menu.');
    }
    ($this->toggle)(['type' => 'option', 'id' => $ownCheese->id, 'available' => false])->assertOk();

    // Back on the shared menu it is the other way round.
    $this->kit->north->refresh()->forceFill(['menu_mode' => BranchMenus::SHARED])->save();
    ($this->toggle)(['type' => 'option', 'id' => $ownCheese->id, 'available' => true])->assertUnprocessable();
    ($this->toggle)(['type' => 'product', 'id' => $this->kit->fries->id, 'available' => false])->assertOk();
});

it('validates the toggle', function (array $body, string $field) {
    ($this->toggle)($body)->assertUnprocessable()->assertJsonValidationErrors($field);
})->with([
    'unknown type' => [['type' => 'combo', 'id' => 1, 'available' => false], 'type'],
    'no id' => [['type' => 'product', 'available' => false], 'id'],
    'no available' => [['type' => 'product', 'id' => 1], 'available'],
    'bad until' => [['type' => 'product', 'id' => 1, 'available' => false, 'until' => 'friday'], 'until'],
]);
