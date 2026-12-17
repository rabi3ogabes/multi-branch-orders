<?php

namespace App\Domain\Notifications\Push;

use App\Domain\Customers\Models\Customer;
use App\Domain\Identity\Enums\ClientApp;
use App\Domain\Identity\Models\Device;
use App\Domain\Notifications\Models\DeviceTopic;
use App\Domain\Orders\Enums\OrderStatus;
use App\Domain\Orders\Models\Order;

/**
 * Keeps a customer's app installs subscribed to the FCM topics they belong
 * to, for marketing broadcasts without token lists:
 *
 *   brand_{brand_id}   every brand they have had an order delivered from
 *   area_{branch_id}   every branch that delivered to them (its delivery area)
 *
 * Only while marketing push is on; turning it off unsubscribes everything.
 * Membership is recorded per device (device_topics) and diffed, so each
 * sync sends only the changes. Gone tokens are deleted.
 */
final class TopicSubscriptions
{
    public function __construct(private readonly PushTopics $topics) {}

    public static function brandTopic(int $brandId): string
    {
        return 'brand_'.$brandId;
    }

    public static function areaTopic(int $branchId): string
    {
        return 'area_'.$branchId;
    }

    /**
     * @return list<string>
     */
    public function desired(Customer $customer): array
    {
        if (! (bool) $customer->getAttribute('push_marketing')) {
            return [];
        }

        $delivered = Order::withoutGlobalScopes()
            ->where('customer_id', $customer->id)
            ->where('status', OrderStatus::Delivered)
            ->get(['brand_id', 'branch_id']);

        $topics = [];
        foreach ($delivered as $order) {
            $topics[] = self::brandTopic($order->brand_id);
            $topics[] = self::areaTopic($order->branch_id);
        }

        $topics = array_values(array_unique($topics));
        sort($topics);

        return $topics;
    }

    /**
     * @return array{subscribed: int, unsubscribed: int}
     */
    public function sync(Customer $customer): array
    {
        $desired = $this->desired($customer);
        $devices = Device::query()
            ->where('user_id', $customer->user_id)
            ->where('app', ClientApp::Customer->value)
            ->get(['id', 'fcm_token']);
        if ($devices->isEmpty()) {
            return ['subscribed' => 0, 'unsubscribed' => 0];
        }

        $current = DeviceTopic::query()->whereIn('device_id', $devices->pluck('id'))->get(['device_id', 'topic'])
            ->groupBy('topic')
            ->map(fn ($rows) => $rows->pluck('device_id')->map(fn ($id) => (int) $id)->all());

        $tokenOf = $devices->mapWithKeys(fn (Device $d) => [$d->id => (string) $d->fcm_token]);
        $tally = ['subscribed' => 0, 'unsubscribed' => 0];
        $gone = [];

        foreach ($desired as $topic) {
            $missing = $devices->pluck('id')->map(fn ($id) => (int) $id)->diff($current->get($topic, []))->values()->all();
            if ($missing === []) {
                continue;
            }
            $tokens = array_values(array_map(fn (int $id): string => (string) $tokenOf[$id], $missing));
            $lost = $this->topics->subscribe($topic, $tokens);
            $gone = [...$gone, ...$lost];
            foreach ($missing as $id) {
                if (! in_array($tokenOf[$id], $lost, true)) {
                    DeviceTopic::query()->firstOrCreate(['device_id' => $id, 'topic' => $topic]);
                    $tally['subscribed']++;
                }
            }
        }

        foreach ($current as $topic => $deviceIds) {
            if (in_array($topic, $desired, true)) {
                continue;
            }
            $tokens = array_values(array_map(fn (int $id): string => (string) $tokenOf[$id], $deviceIds));
            $gone = [...$gone, ...$this->topics->unsubscribe((string) $topic, $tokens)];
            DeviceTopic::query()->whereIn('device_id', $deviceIds)->where('topic', $topic)->delete();
            $tally['unsubscribed'] += count($deviceIds);
        }

        if ($gone !== []) {
            Device::query()->whereIn('fcm_token', array_values(array_unique($gone)))->delete();
        }

        return $tally;
    }
}
