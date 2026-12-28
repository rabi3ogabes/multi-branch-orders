<?php

use App\Domain\Analytics\PrepTime\ActivePrepModels;
use App\Domain\Analytics\PrepTime\Models\PrepTimeModel;
use App\Domain\Analytics\PrepTime\PrepEstimate;
use App\Domain\Analytics\PrepTime\PrepFeatures;
use App\Domain\Analytics\PrepTime\PrepHistory;
use App\Domain\Analytics\PrepTime\PrepModelStatus;
use App\Domain\Analytics\PrepTime\PrepModelTrainer;
use App\Domain\Branches\Models\Branch;
use App\Domain\Identity\Enums\Role;
use App\Domain\Orders\Enums\OrderStatus;
use App\Domain\Orders\Models\Order;
use App\Domain\Orders\OrderStateMachine;
use App\Domain\Orders\Support\Actor;
use App\Domain\Orders\Support\PrepTimePredictor;
use App\Filament\Pages\PrepTimeModels;
use App\Models\User;
use Carbon\CarbonImmutable;
use Filament\Facades\Filament;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\Support\OrderKit;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->kit = OrderKit::build();
    $this->now = CarbonImmutable::parse('2026-12-16 21:00', 'UTC');
    CarbonImmutable::setTestNow($this->now);

    /** A finished order of $branch with one line per [minutes, quantity]. */
    $this->finished = function (Branch $branch, CarbonImmutable $accepted, ?CarbonImmutable $ready, array $lines, array $overrides = []): Order {
        $order = $this->kit->order($branch, [
            'status' => $ready === null ? 'cancelled_by_branch' : 'delivered',
            'accepted_at' => $accepted, 'ready_actual_at' => $ready,
            'actual_prep_min' => $ready === null ? null : (int) round($accepted->diffInMinutes($ready)), ...$overrides,
        ]);
        foreach ($lines as [$minutes, $quantity]) {
            DB::table('order_items')->insert([
                'order_id' => $order->id, 'name_en' => 'Dish', 'name_ar' => 'طبق', 'unit_price' => 1000,
                'quantity' => $quantity, 'line_total' => 1000 * $quantity, 'prep_minutes' => $minutes,
                'created_at' => $accepted, 'updated_at' => $accepted,
            ]);
        }

        return $order;
    };

    /**
     * 60 orders, two hours apart (no queue), one line each, whose kitchen
     * takes −1 + slowest + 4 × units minutes; v1 says slowest + 0.25 ×
     * slowest × (units − 1).
     */
    $this->history = function (Branch $branch): void {
        foreach (range(0, 59) as $i) {
            $minutes = [5, 10, 15, 20][$i % 4];
            $quantity = 1 + intdiv($i, 4) % 3;
            $accepted = $this->now->subDays(20)->addHours(2 * $i);
            ($this->finished)($branch, $accepted, $accepted->addMinutes(-1 + $minutes + 4 * $quantity), [[$minutes, $quantity]]);
        }
    };

    $this->activeModel = fn (Branch $branch, array $coefficients, float $intercept, int $version = 1): PrepTimeModel => PrepTimeModel::query()->create([
        'branch_id' => $branch->id, 'version' => $version, 'status' => PrepModelStatus::Activated, 'active' => true,
        'features' => PrepFeatures::NAMES, 'coefficients' => $coefficients, 'intercept' => $intercept, 'lambda' => 0.05,
        'samples' => 250, 'train_samples' => 200, 'holdout_samples' => 50, 'mae_v1' => 4.0, 'mae_v2' => 2.0,
        'window_from' => $this->now->subDays(60), 'window_to' => $this->now, 'trained_at' => $this->now,
    ]);

    $this->burger = [['minutes' => 10, 'quantity' => 1]];
});

afterEach(fn () => CarbonImmutable::setTestNow());

it('rebuilds the queue at accept time and the actual prep from history', function () {
    $at = $this->now->subDays(3)->setTime(7, 0);
    $a = ($this->finished)($this->kit->north, $at, $at->addMinutes(30), [[10, 1], [5, 2]]);
    ($this->finished)($this->kit->north, $at->addMinutes(2), null, [[10, 1]], ['cancelled_at' => $at->addMinutes(3)]);
    $b = ($this->finished)($this->kit->north, $at->addMinutes(10), $at->addMinutes(20), [[10, 1]]);
    $c = ($this->finished)($this->kit->north, $at->addMinutes(25), $at->addMinutes(40), [[15, 1]]);
    // Another branch never counts.
    ($this->finished)($this->kit->south, $at->addMinutes(1), $at->addMinutes(50), [[10, 1]]);

    $samples = app(PrepHistory::class)->samples($this->kit->north, $this->now->subDays(60), $this->now);

    expect($samples)->toHaveCount(3)
        // A: nothing cooking. B: only A (the cancelled order left at :03). C: A (B is ready).
        ->and(array_map(fn ($s) => $s->features['queue'], $samples))->toBe([0.0, 1.0, 1.0])
        ->and(array_map(fn ($s) => $s->target, $samples))->toBe([30.0, 10.0, 15.0])
        ->and($samples[0]->features['v1'])->toBe(PrepFeatures::v1Minutes([['minutes' => 10, 'quantity' => 1], ['minutes' => 5, 'quantity' => 2]], 0, 2))
        ->and($samples[0]->features['units'])->toBe(3.0)
        ->and($samples[0]->features['sum_minutes'])->toBe(20.0)
        // 07:00 UTC is 10:00 in Riyadh; 13 Dec 2026 is a Sunday.
        ->and($samples[0]->features['hour_cos'])->toEqualWithDelta(cos(2 * M_PI * 10 / 24), 1e-9)
        ->and($samples[0]->features['weekend'])->toBe(0.0)
        ->and($samples[0]->acceptedAt->equalTo($a->accepted_at))->toBeTrue()
        ->and($samples[1]->acceptedAt->equalTo($b->accepted_at))->toBeTrue()
        ->and($samples[2]->acceptedAt->equalTo($c->accepted_at))->toBeTrue();
});

it('trains on history, activates v2 and keeps every run as history', function () {
    ($this->history)($this->kit->north);
    $this->kit->setting('prep.v2_min_samples', 40);

    $first = app(PrepModelTrainer::class)->train($this->kit->north);

    expect($first->status)->toBe(PrepModelStatus::Activated)
        ->and($first->active)->toBeTrue()
        ->and($first->version)->toBe(1)
        ->and($first->samples)->toBe(60)
        ->and($first->holdout_samples)->toBe(12)
        ->and($first->mae_v2)->toBeLessThan(1.0)
        ->and($first->mae_v1)->toBeGreaterThan(3.0)
        ->and($first->features)->toBe(PrepFeatures::NAMES)
        ->and($first->window_from->equalTo($this->now->subDays(60)))->toBeTrue();

    // 15-min dish ×2: the kitchen takes −1 + 15 + 8 = 22, v1 says 19.
    $lines = [['minutes' => 15, 'quantity' => 2]];
    expect(app(PrepTimePredictor::class)->estimate($this->kit->north, $lines, 0))
        ->toEqual(new PrepEstimate(22, 'v2.1'));

    $second = app(PrepModelTrainer::class)->train($this->kit->north);
    expect($second->version)->toBe(2)
        ->and($first->refresh()->active)->toBeFalse()
        ->and(PrepTimeModel::query()->where('branch_id', $this->kit->north->id)->count())->toBe(2)
        ->and(PrepTimeModel::query()->where('branch_id', $this->kit->north->id)->where('active', true)->pluck('id')->all())->toBe([$second->id]);
});

it('falls back to v1 when the data is thin, retiring the old model', function () {
    ($this->history)($this->kit->north);
    $old = ($this->activeModel)($this->kit->north, ['v1' => 1.0], 5.0);

    // Default minimum is 200 orders; there are 60.
    $model = app(PrepModelTrainer::class)->train($this->kit->north);

    expect($model->status)->toBe(PrepModelStatus::ThinData)
        ->and($model->active)->toBeFalse()
        ->and($model->version)->toBe(2)
        ->and($old->refresh()->active)->toBeFalse()
        ->and(app(PrepTimePredictor::class)->estimate($this->kit->north, $this->burger, 0))->toEqual(new PrepEstimate(10, 'v1'));
});

it('leaves the window out of training', function () {
    ($this->history)($this->kit->north);
    $this->kit->setting('prep.v2_window_days', 10);

    // All history is 18–20 days old.
    expect(app(PrepModelTrainer::class)->train($this->kit->north)->samples)->toBe(0);
});

it('predicts with the active model, clamped, plus busy extra', function () {
    ($this->activeModel)($this->kit->north, ['v1' => 1.0, 'queue' => 1.0], 1.0, 4);
    $predictor = app(PrepTimePredictor::class);

    // v1 = 10 + 2 × 3 queued = 16; v2 = 1 + 16 + 3 = 20.
    expect($predictor->estimate($this->kit->north, $this->burger, 3))->toEqual(new PrepEstimate(20, 'v2.4'))
        ->and($predictor->predict($this->kit->north, $this->burger, 3))->toBe(20)
        ->and($predictor->predict($this->kit->north, [], 3))->toBe(0);

    $this->kit->north->forceFill(['status' => 'busy', 'busy_extra_minutes' => 7])->save();
    expect($predictor->predict($this->kit->north->refresh(), $this->burger, 3))->toBe(27);

    // The other branch has no model: v1, unchanged.
    expect($predictor->estimate($this->kit->south, $this->burger, 3))->toEqual(new PrepEstimate(16, 'v1'));
});

it('clamps a wild model to the band around v1', function () {
    $predictor = app(PrepTimePredictor::class);

    ($this->activeModel)($this->kit->north, ['v1' => 10.0], 0.0);
    expect($predictor->predict($this->kit->north, $this->burger, 0))->toBe(25); // 2.5 × v1

    ($this->activeModel)($this->kit->south, ['v1' => 0.0], -50.0);
    expect($predictor->predict($this->kit->south, $this->burger, 0))->toBe(10); // the slowest item
});

it('ignores v2 when it is switched off', function () {
    ($this->activeModel)($this->kit->north, ['v1' => 1.0], 6.0);
    $this->kit->setting('prep.v2_enabled', false);

    expect(app(PrepTimePredictor::class)->estimate($this->kit->north, $this->burger, 0))->toEqual(new PrepEstimate(10, 'v1'));
});

it('caches the active model until the branch is retrained', function () {
    $model = ($this->activeModel)($this->kit->north, ['v1' => 1.0], 1.0);
    $predictor = app(PrepTimePredictor::class);
    expect($predictor->predict($this->kit->north, $this->burger, 0))->toBe(11);

    $model->forceFill(['intercept' => 5.0])->save();
    expect($predictor->predict($this->kit->north, $this->burger, 0))->toBe(11);

    app(ActivePrepModels::class)->forget($this->kit->north->id);
    expect($predictor->predict($this->kit->north, $this->burger, 0))->toBe(15);

    // Training forgets the cache too: thin data retires the model at once.
    app(PrepModelTrainer::class)->train($this->kit->north);
    expect($predictor->estimate($this->kit->north, $this->burger, 0))->toEqual(new PrepEstimate(10, 'v1'));
});

it('records which model predicted the prep time on accept', function () {
    $machine = app(OrderStateMachine::class);
    $pending = function () {
        $order = $this->kit->order($this->kit->north, ['status' => 'pending_acceptance']);
        $order->items()->create(['product_id' => $this->kit->burger->id, 'name_en' => 'Burger', 'name_ar' => 'برجر', 'unit_price' => 3000, 'quantity' => 1, 'line_total' => 3000, 'prep_minutes' => 10]);

        return $order;
    };

    $v1 = $pending();
    $machine->transition($v1, OrderStatus::Accepted, Actor::staff($this->kit->northStaff));
    expect($v1->refresh()->prep_model)->toBe('v1')->and($v1->predicted_prep_min)->toBe(10);

    $kitchen = $pending();
    $machine->transition($kitchen, OrderStatus::Accepted, Actor::staff($this->kit->northStaff), ['prep_minutes' => 25]);
    expect($kitchen->refresh()->prep_model)->toBe('kitchen')->and($kitchen->predicted_prep_min)->toBe(25);

    ($this->activeModel)($this->kit->north, ['v1' => 1.0], 3.0, 2);
    app(ActivePrepModels::class)->forget($this->kit->north->id);
    $v2 = $pending();
    $machine->transition($v2, OrderStatus::Accepted, Actor::staff($this->kit->northStaff));
    // v1 = 10 + 2 × 2 accepted orders still in the kitchen = 14; v2 = 17.
    expect($v2->refresh()->prep_model)->toBe('v2.2')->and($v2->predicted_prep_min)->toBe(17);
});

it('retrains every active branch, or one, from the command', function () {
    ($this->history)($this->kit->north);
    $this->kit->setting('prep.v2_min_samples', 40);

    $this->artisan('prep:train')
        ->expectsOutputToContain('2 branch(es): 1 activated, 1 thin data')
        ->assertSuccessful();

    $this->artisan('prep:train', ['--branch' => (string) $this->kit->south->id])->assertSuccessful();
    expect(PrepTimeModel::query()->where('branch_id', $this->kit->south->id)->count())->toBe(2)
        ->and(PrepTimeModel::query()->where('branch_id', $this->kit->north->id)->count())->toBe(1);

    $this->artisan('prep:train', ['--branch' => 'north'])->assertFailed();
    $this->artisan('prep:train', ['--branch' => '999999'])->assertFailed();
});

it('schedules the nightly retrain', function () {
    $event = collect(app(Schedule::class)->events())->first(fn ($e) => str_contains((string) $e->command, 'prep:train'));

    expect($event)->not->toBeNull()
        ->and($event->expression)->toBe('45 3 * * *')
        ->and($event->withoutOverlapping)->toBeTrue()
        ->and($event->onOneServer)->toBeTrue();
});

it('shows HQ each branch model and retrains on demand', function () {
    Filament::setCurrentPanel('admin');
    $hq = User::factory()->staff(Role::HqAdmin, $this->kit->company->id)->create()->refresh();
    ($this->activeModel)($this->kit->north, ['v1' => 1.0], 1.0, 3);
    $this->actingAs($hq);

    $this->get('/admin/prep-time-models')->assertOk()->assertSee('Prep-time model');

    Livewire::test(PrepTimeModels::class)
        ->assertCanSeeTableRecords([$this->kit->north, $this->kit->south])
        ->assertTableColumnStateSet('model_in_use', 'v2.3', $this->kit->north)
        ->assertTableColumnStateSet('model_in_use', 'v1', $this->kit->south)
        ->assertTableColumnStateSet('improvement', '+50.0%', $this->kit->north)
        ->callTableAction('retrain', $this->kit->south)
        ->assertHasNoTableActionErrors();

    expect(PrepTimeModel::query()->where('branch_id', $this->kit->south->id)->first()?->status)->toBe(PrepModelStatus::ThinData);
});

it('keeps the page to HQ', function () {
    $this->actingAs($this->kit->manager($this->kit->north));

    $this->get('/admin/prep-time-models')->assertForbidden();
});
