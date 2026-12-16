<?php

use App\Domain\Branches\Enums\BranchStatus;
use App\Domain\Branches\Events\BranchStatusChanged;
use App\Domain\Branches\Support\OpeningHours;
use App\Domain\Orders\Support\OverloadGuard;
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
    $this->url = "/api/v1/branches/{$this->kit->north->id}/controls";
    $this->control = fn (array $body, $user = null) => $this->actingAsApp($user ?? $this->kit->northStaff, 'restaurant')->postJson($this->url, $body);
});

it('puts the branch in busy mode with extra minutes, as a manual change', function () {
    Event::fake([BranchStatusChanged::class]);
    $this->kit->north->forceFill(['auto_throttled' => true])->save();

    ($this->control)(['action' => 'busy', 'minutes' => 20])
        ->assertOk()
        ->assertJsonPath('data.id', $this->kit->north->id)
        ->assertJsonPath('data.status', 'busy')
        ->assertJsonPath('data.busy_extra_minutes', 20)
        ->assertJsonPath('data.role', 'branch_staff');

    $branch = $this->kit->north->refresh();
    expect($branch->status)->toBe(BranchStatus::Busy)
        ->and($branch->busy_extra_minutes)->toBe(20)
        ->and($branch->auto_throttled)->toBeFalse();
    Event::assertDispatched(BranchStatusChanged::class, fn ($e) => $e->reason === 'manual' && $e->branch->is($branch));
});

it('keeps a manual busy when the kitchen empties', function () {
    ($this->control)(['action' => 'busy', 'minutes' => 10])->assertOk();

    app(OverloadGuard::class)->evaluate($this->kit->north->refresh());

    expect($this->kit->north->refresh()->status)->toBe(BranchStatus::Busy);
});

it('pauses new orders and reopens on its own', function () {
    ($this->control)(['action' => 'pause', 'minutes' => 30])
        ->assertOk()
        ->assertJsonPath('data.status', 'paused')
        ->assertJsonPath('data.paused_until', '2026-12-16T09:30:00Z');

    $this->postJson('/api/v1/orders/quote', $this->kit->pickup($this->kit->north))
        ->assertUnprocessable()->assertJsonPath('reason', 'paused');

    $this->travelTo(CarbonImmutable::parse('2026-12-16 09:30:01', 'UTC'));
    $this->postJson('/api/v1/orders/quote', $this->kit->pickup($this->kit->north))->assertOk();
});

it('lets a manager close for today, until the next day’s opening', function () {
    ($this->control)(['action' => 'close_today'], $this->kit->manager($this->kit->north))
        ->assertOk()
        ->assertJsonPath('data.status', 'closed')
        ->assertJsonPath('data.role', 'branch_manager')
        // 10:00 tomorrow in Riyadh.
        ->assertJsonPath('data.paused_until', '2026-12-17T07:00:00Z');

    $this->postJson('/api/v1/orders/quote', $this->kit->pickup($this->kit->north))
        ->assertUnprocessable()->assertJsonPath('reason', 'closed');

    $this->travelTo(CarbonImmutable::parse('2026-12-17 07:00:00', 'UTC'));
    $this->postJson('/api/v1/orders/quote', $this->kit->pickup($this->kit->north))->assertOk();
    expect($this->kit->north->refresh()->effectiveStatus())->toBe(BranchStatus::Open);
});

it('refuses close_today to branch staff, in their language', function () {
    ($this->control)(['action' => 'close_today'])
        ->assertForbidden()
        ->assertJsonPath('message', 'Only a branch manager can close the branch for today.');

    $this->actingAsApp($this->kit->northStaff, 'restaurant')->withHeader('Accept-Language', 'ar')
        ->postJson($this->url, ['action' => 'close_today'])
        ->assertForbidden()
        ->assertJsonPath('message', 'إغلاق الفرع لبقية اليوم متاح لمدير الفرع فقط.');

    expect($this->kit->north->refresh()->status)->toBe(BranchStatus::Open);
});

it('opens again, clearing busy, pause and closed', function () {
    $this->kit->north->forceFill(['status' => BranchStatus::Closed, 'paused_until' => now()->addHours(3), 'busy_extra_minutes' => 30])->save();

    ($this->control)(['action' => 'open'])
        ->assertOk()
        ->assertJsonPath('data.status', 'open')
        ->assertJsonPath('data.paused_until', null);

    $branch = $this->kit->north->refresh();
    expect($branch->paused_until)->toBeNull()->and($branch->busy_extra_minutes)->toBe(0);
});

it('validates the action and its minutes', function (array $body, string $field) {
    ($this->control)($body)->assertUnprocessable()->assertJsonValidationErrors($field);
})->with([
    'unknown action' => [['action' => 'nap'], 'action'],
    'busy without minutes' => [['action' => 'busy'], 'minutes'],
    'busy 15' => [['action' => 'busy', 'minutes' => 15], 'minutes'],
    'pause 20' => [['action' => 'pause', 'minutes' => 20], 'minutes'],
    'open with minutes' => [['action' => 'open', 'minutes' => 10], 'minutes'],
]);

it('explains bad minutes in the user’s language', function () {
    ($this->control)(['action' => 'pause', 'minutes' => 5])
        ->assertJsonPath('errors.minutes.0', 'Choose a pause of 15, 30 or 60 minutes.');
});
