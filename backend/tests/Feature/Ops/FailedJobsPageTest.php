<?php

use App\Domain\Ops\Models\FailedJob;
use App\Filament\Pages\FailedJobs;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\Feature\Ops\OpsKit;
use Tests\Support\World;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->world = World::build();
    Filament::setCurrentPanel('admin');
    config(['queue.default' => 'database']);
});

it('opens for HQ admins only', function () {
    $this->actingAs($this->world->hq)->get('/admin/failed-jobs')->assertOk();

    foreach (['brandManager', 'branchManager'] as $who) {
        $this->actingAs($this->world->{$who})->get('/admin/failed-jobs')->assertForbidden();
    }
    foreach (['customer', 'staff', 'driver'] as $who) {
        $this->actingAs($this->world->{$who})->get('/admin/failed-jobs')->assertForbidden();
    }
});

it('lists failed jobs without their data or stack trace, in Arabic too', function () {
    OpsKit::failJob();
    $this->actingAs($this->world->hq);

    Livewire::test(FailedJobs::class)
        ->assertCanSeeTableRecords(FailedJob::query()->get())
        ->assertSee('NotifyCustomerOfOrderStatus')
        ->assertSee('RuntimeException: FCM answered 503')
        ->assertDontSee('stack frame')
        ->assertDontSee('commandName');

    app()->setLocale('ar');
    Livewire::test(FailedJobs::class)->assertSee('المهام الفاشلة');
});

it('puts a job back on the queue and removes it from the list', function () {
    $uuid = OpsKit::failJob();
    $this->actingAs($this->world->hq);

    Livewire::test(FailedJobs::class)
        ->callTableAction('retry', FailedJob::query()->where('uuid', $uuid)->sole())
        ->assertHasNoTableActionErrors();

    expect(FailedJob::query()->count())->toBe(0)
        ->and(DB::table('jobs')->count())->toBe(1);
});

it('forgets a job for good', function () {
    $uuid = OpsKit::failJob();
    $keep = OpsKit::failJob();
    $this->actingAs($this->world->hq);

    Livewire::test(FailedJobs::class)
        ->callTableAction('forget', FailedJob::query()->where('uuid', $uuid)->sole());

    expect(FailedJob::query()->pluck('uuid')->all())->toBe([$keep])
        ->and(DB::table('jobs')->count())->toBe(0);
});

it('retries and forgets in bulk', function () {
    foreach (range(1, 3) as $_) {
        OpsKit::failJob();
    }
    $this->actingAs($this->world->hq);
    $jobs = FailedJob::query()->orderBy('id')->get();

    Livewire::test(FailedJobs::class)->callTableBulkAction('retry_selected', $jobs->take(2));
    expect(FailedJob::query()->count())->toBe(1)
        ->and(DB::table('jobs')->count())->toBe(2);

    Livewire::test(FailedJobs::class)->callTableBulkAction('forget_selected', FailedJob::query()->get());
    expect(FailedJob::query()->count())->toBe(0);
});
