<?php

use App\Domain\Shared\Settings\Setting;
use App\Domain\Shared\Settings\SettingLevel;
use App\Domain\Shared\Settings\SettingScope;
use App\Domain\Shared\Settings\SettingsService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->settings = app(SettingsService::class);
    $this->scope = new SettingScope(companyId: 1, brandId: 10, branchId: 100);
});

it('falls back to config defaults', function () {
    expect($this->settings->get('order.acceptance_timeout_seconds', $this->scope))->toBe(60)
        ->and($this->settings->get('unknown.key', $this->scope, 'fallback'))->toBe('fallback');
});

it('cascades branch over brand over company over global', function () {
    $s = $this->settings;
    $s->set('order.busy_extra_minutes', 5, SettingLevel::Global);
    expect($s->get('order.busy_extra_minutes', $this->scope))->toBe(5);

    $s->set('order.busy_extra_minutes', 10, SettingLevel::Company, 1);
    expect($s->get('order.busy_extra_minutes', $this->scope))->toBe(10);

    $s->set('order.busy_extra_minutes', 20, SettingLevel::Brand, 10);
    expect($s->get('order.busy_extra_minutes', $this->scope))->toBe(20)
        ->and($s->sourceOf('order.busy_extra_minutes', $this->scope))->toBe(SettingLevel::Brand);

    $s->set('order.busy_extra_minutes', 30, SettingLevel::Branch, 100);
    expect($s->get('order.busy_extra_minutes', $this->scope))->toBe(30);

    // A sister branch of the same brand still inherits from the brand.
    $sister = new SettingScope(companyId: 1, brandId: 10, branchId: 101);
    expect($s->get('order.busy_extra_minutes', $sister))->toBe(20);
});

it('keeps value types, including false and null', function () {
    $s = $this->settings;
    $s->set('order.auto_accept', true, SettingLevel::Brand, 10);
    $s->set('order.auto_accept', false, SettingLevel::Branch, 100);
    $s->set('marketing.quiet_hours_start', null, SettingLevel::Branch, 100);

    expect($s->get('order.auto_accept', $this->scope))->toBeFalse()
        ->and($s->get('marketing.quiet_hours_start', $this->scope))->toBeNull();
});

it('inherits again after an override is removed', function () {
    $s = $this->settings;
    $s->set('dispatch.offer_timeout_seconds', 45, SettingLevel::Branch, 100);
    $s->forget('dispatch.offer_timeout_seconds', SettingLevel::Branch, 100);

    expect($s->get('dispatch.offer_timeout_seconds', $this->scope))->toBe(30);
});

it('serves repeat reads from cache', function () {
    $this->settings->set('order.auto_accept', true, SettingLevel::Branch, 100);
    // A key with no override walks (and caches) every level.
    $this->settings->get('order.acceptance_timeout_seconds', $this->scope);

    DB::enableQueryLog();
    $this->settings->get('order.auto_accept', $this->scope);
    $this->settings->get('order.acceptance_timeout_seconds', $this->scope);

    expect(DB::getQueryLog())->toBeEmpty();
});

it('rejects a scope id that does not match the level', function () {
    $this->settings->set('x', 1, SettingLevel::Branch);
})->throws(InvalidArgumentException::class);

it('sees a value another process changed from the next request or job on', function () {
    $key = 'dispatch.offer_timeout_seconds';
    $this->settings->set($key, 45, SettingLevel::Branch, 100);
    expect($this->settings->get($key, $this->scope))->toBe(45);

    // Another process saves a new value: the shared cache is cleared, not this one's memory.
    Setting::query()->where('key', $key)->update(['value' => '20']);
    cache()->forget('settings:branch:100');

    // What the queue worker does between two jobs. The service itself lives on.
    app()->forgetScopedInstances();
    expect($this->settings->get($key, $this->scope))->toBe(20);
});
