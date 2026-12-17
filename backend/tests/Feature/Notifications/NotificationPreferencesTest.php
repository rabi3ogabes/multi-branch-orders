<?php

use App\Domain\Customers\Models\Customer;
use App\Domain\Identity\Models\Device;
use App\Domain\Notifications\Models\DeviceTopic;
use App\Domain\Notifications\Push\TopicSubscriptions;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Notifications\Fakes\FakeWhatsApp;
use Tests\Feature\Notifications\Fakes\RecordingPush;
use Tests\Support\OrderKit;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->kit = OrderKit::build();
    $this->push = RecordingPush::install($this->app);
    $this->wa = FakeWhatsApp::install($this->app);
    config(['whatsapp.display_number' => '+966500001234']);
});

it('answers the defaults in the contract shape', function () {
    $this->actingAsApp($this->kit->customer, 'customer')
        ->getJson('/api/v1/me/notification-preferences')
        ->assertOk()
        ->assertExactJson(['data' => [
            'order_updates' => ['push' => true, 'whatsapp' => true, 'email' => true],
            'marketing' => ['push' => true, 'whatsapp' => false],
            'whatsapp' => ['opted_out' => false, 'display_number' => '+966500001234'],
        ]]);
});

it('reports a WhatsApp STOP as opted out', function () {
    $this->wa->stopped[] = $this->kit->customer->phone;
    config(['whatsapp.display_number' => null]);

    $this->actingAsApp($this->kit->customer, 'customer')
        ->getJson('/api/v1/me/notification-preferences')
        ->assertOk()
        ->assertJsonPath('data.whatsapp.opted_out', true)
        ->assertJsonPath('data.whatsapp.display_number', null);
});

it('updates only the switches sent, keeping push_opt_in and wa_opt_in in sync', function () {
    $this->actingAsApp($this->kit->customer, 'customer')
        ->putJson('/api/v1/me/notification-preferences', [
            'order_updates' => ['push' => false],
            'marketing' => ['whatsapp' => true],
        ])
        ->assertOk()
        ->assertJsonPath('data.order_updates', ['push' => false, 'whatsapp' => true, 'email' => true])
        ->assertJsonPath('data.marketing', ['push' => true, 'whatsapp' => true]);

    $customer = Customer::for($this->kit->customer);
    expect($customer->push_opt_in)->toBeFalse()
        ->and($customer->wa_opt_in)->toBeTrue();

    // PATCH /me's switches and these are the same columns.
    $this->patchJson('/api/v1/me', ['push_opt_in' => true])->assertOk();
    $this->getJson('/api/v1/me/notification-preferences')->assertJsonPath('data.order_updates.push', true);

    $this->putJson('/api/v1/me/notification-preferences', ['order_updates' => ['whatsapp' => false, 'email' => false]])
        ->assertOk()
        ->assertJsonPath('data.order_updates', ['push' => true, 'whatsapp' => false, 'email' => false]);
});

it('validates the switches', function () {
    $this->actingAsApp($this->kit->customer, 'customer')
        ->putJson('/api/v1/me/notification-preferences', [
            'order_updates' => ['push' => 'maybe', 'sms' => true],
            'marketing' => 'yes',
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['order_updates', 'order_updates.push', 'marketing']);
});

it('is for signed-in customers in the customer app only', function () {
    $this->getJson('/api/v1/me/notification-preferences')->assertUnauthorized();

    $this->actingAsApp($this->kit->northStaff, 'restaurant')->getJson('/api/v1/me/notification-preferences')->assertForbidden();
    $this->actingAsApp($this->kit->northStaff, 'restaurant')->putJson('/api/v1/me/notification-preferences', [])->assertForbidden();
});

it('leaves the brand and area topics when marketing push is turned off, and rejoins when back on', function () {
    $device = Device::query()->create([
        'user_id' => $this->kit->customer->id, 'fcm_token' => 'customer-phone', 'platform' => 'web', 'app' => 'customer',
    ]);
    $this->kit->order($this->kit->north);
    $customer = Customer::for($this->kit->customer);
    app(TopicSubscriptions::class)->sync($customer);

    $topics = fn () => DeviceTopic::query()->where('device_id', $device->id)->orderBy('topic')->pluck('topic')->all();
    $brand = 'brand_'.$this->kit->brand->id;
    $area = 'area_'.$this->kit->north->id;
    expect($topics())->toBe([$area, $brand]);

    $this->actingAsApp($this->kit->customer, 'customer')
        ->putJson('/api/v1/me/notification-preferences', ['marketing' => ['push' => false]])
        ->assertOk()->assertJsonPath('data.marketing.push', false);
    expect($topics())->toBe([])
        ->and(collect($this->push->topicOps)->where('op', 'unsubscribe')->pluck('topic')->sort()->values()->all())->toBe([$area, $brand]);

    $this->putJson('/api/v1/me/notification-preferences', ['marketing' => ['push' => true]])->assertOk();
    expect($topics())->toBe([$area, $brand]);
});
