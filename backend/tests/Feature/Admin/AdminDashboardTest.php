<?php

use App\Domain\Customers\Models\Customer;
use App\Domain\Orders\Models\Order;
use App\Filament\Navigation\AdminNavigationGroup;
use App\Filament\Widgets\BranchLeaderboard;
use App\Filament\Widgets\DashboardFigures;
use App\Filament\Widgets\DashboardWelcome;
use App\Filament\Widgets\OrdersTrend;
use App\Filament\Widgets\TodayStats;
use Carbon\CarbonImmutable;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\Support\World;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-20 12:00:00', 'UTC'));
    Filament::setCurrentPanel('admin');
    $this->world = World::build();

    $this->order = function (string $branch, string $status, int $total, ?CarbonImmutable $at = null): Order {
        $b = $this->world->branches[$branch];
        $order = Order::query()->create([
            'code' => Order::newCode(), 'company_id' => $b->company_id, 'brand_id' => $b->brand_id, 'branch_id' => $b->id, 'original_branch_id' => $b->id,
            'customer_id' => Customer::for($this->world->customer)->id, 'type' => 'pickup', 'status' => $status,
            'subtotal' => $total, 'total' => $total, 'currency' => 'SAR', 'payment_method' => 'cash', 'payment_status' => 'pending',
            'predicted_prep_min' => 10, 'quoted_eta_min' => 20, 'promised_at' => CarbonImmutable::now()->addMinutes(20),
            'idempotency_key' => 'dash-'.Str::random(8), 'request_hash' => 'x',
        ]);
        if ($at !== null) {
            $order->forceFill(['created_at' => $at])->save();
        }

        return $order;
    };
});

it('shows the maroon theme, the greeting and the shortcuts on the dashboard', function () {
    $this->actingAs($this->world->hq)->get('/admin')
        ->assertOk()
        ->assertSee('css/sufra/admin.css', false)
        ->assertSee('js/sufra/admin-nav.js', false)
        ->assertSee('brand/sufra-horizontal-on-maroon.svg?v=', false)
        ->assertSee(__('admin_dashboard.links.control_tower'))
        ->assertSee(__('admin_dashboard.links.reports'));
});

it('groups the menu into the eight sections, in order', function () {
    $this->actingAs($this->world->hq);

    $labels = collect(Filament::getCurrentPanel()->getNavigation())
        ->map(fn ($group) => $group->getLabel())
        ->filter()
        ->values()
        ->all();

    $expected = collect(AdminNavigationGroup::cases())->map->getLabel()->all();

    expect($labels)->toBe(array_values(array_intersect($expected, $labels)))
        ->and($labels)->toContain(__('admin_nav.groups.operations'), __('admin_nav.groups.brands'), __('admin_nav.groups.menu'), __('admin_nav.groups.settings'));
});

it('translates the section names', function () {
    app()->setLocale('ar');

    expect(AdminNavigationGroup::Operations->getLabel())->toBe('العمليات')
        ->and(AdminNavigationGroup::Loyalty->getLabel())->toBe('الولاء');
});

it('counts today\'s orders and revenue for the viewer\'s branches only', function () {
    ($this->order)('a1', 'delivered', 4000);
    ($this->order)('a2', 'preparing', 2500);
    ($this->order)('a1', 'rejected', 9900);
    ($this->order)('b1', 'delivered', 7000);
    ($this->order)('a1', 'delivered', 1500, CarbonImmutable::now()->subDays(3));

    $this->actingAs($this->world->brandManager);

    $trend = DashboardFigures::trend();
    expect($trend['orders'])->toHaveCount(DashboardFigures::TREND_DAYS)
        ->and(array_sum($trend['orders']))->toBe(4)
        ->and(end($trend['orders']))->toBe(3)
        ->and(end($trend['revenue']))->toBe(6500)
        ->and(DashboardFigures::snapshot()->totals->ordersToday)->toBe(3);

    Livewire::test(TodayStats::class)->assertOk()->assertSee(__('admin_dashboard.today.orders'));
    Livewire::test(OrdersTrend::class)->assertOk();
    Livewire::test(DashboardWelcome::class)->assertOk();
    Livewire::test(BranchLeaderboard::class)
        ->assertOk()
        ->assertSee($this->world->branches['a1']->name_en)
        ->assertDontSee($this->world->branches['b1']->name_en);
});

it('shows a calm empty board when there are no orders yet', function () {
    $this->actingAs($this->world->branchManager);

    Livewire::test(BranchLeaderboard::class)->assertOk()->assertSee(trans_choice('admin_dashboard.board.orders', 0, ['count' => 0]));
});
