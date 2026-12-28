<?php

namespace App\Domain\Orders\Board;

use App\Domain\Orders\Enums\OrderType;
use App\Domain\Orders\Models\Order;
use App\Domain\Orders\Models\OrderEvent;
use App\Domain\Orders\Models\OrderItem;
use App\Domain\Orders\Models\OrderItemOption;
use App\Filament\Support\Money;
use App\Models\User;

/**
 * One order as the branch board's side sheet shows it: who, what, where,
 * how it is paid, and every step it has taken so far.
 */
final class OrderSheet
{
    /** @return array<string, mixed> */
    public static function for(Order $order, string $timezone): array
    {
        $order->loadMissing(['items.options', 'events', 'customer.user', 'driver']);
        $arabic = app()->getLocale() === 'ar';
        $name = fn (string $en, string $ar): string => $arabic && $ar !== '' ? $ar : $en;
        $money = fn (int $minor): string => Money::formatIn($minor, $order->currency);
        $address = is_array($order->delivery_address) ? $order->delivery_address : [];
        $vehicle = is_array($order->vehicle) ? $order->vehicle : [];
        $lanes = $order->branch->laneNames();
        $managers = self::managers($order);

        return [
            'id' => $order->id,
            'code' => $order->code,
            'group' => BranchBoard::groupOf($order->status),
            'status' => $order->status->value,
            'status_label' => $order->statusLabel(),
            'type' => $order->type->value,
            'type_label' => __('branch_board.types.'.$order->type->value),
            'placed' => $order->created_at->setTimezone($timezone)->format('d/m · H:i'),
            'promised' => $order->promised_at?->setTimezone($timezone)->format('H:i'),
            'pickup_at' => $order->pickup_at?->setTimezone($timezone)->format('H:i'),
            'channel' => __('branch_board.channels.'.$order->channel->value),
            'customer' => $order->customer->user->name ?? null,
            'phone' => ($address['phone'] ?? null) ?: ($order->customer->user->phone ?? null),
            'address' => $order->type === OrderType::Delivery
                ? array_values(array_filter([
                    $address['label'] ?? null,
                    $address['street'] ?? null,
                    implode(' · ', array_filter([
                        isset($address['zone']) && $address['zone'] !== '' ? BranchBoard::say('branch_board.sheet.zone', ['value' => $address['zone']]) : null,
                        isset($address['building']) && $address['building'] !== '' ? BranchBoard::say('branch_board.sheet.building', ['value' => $address['building']]) : null,
                        isset($address['floor']) && $address['floor'] !== '' ? BranchBoard::say('branch_board.sheet.floor', ['value' => $address['floor']]) : null,
                        isset($address['apartment']) && $address['apartment'] !== '' ? BranchBoard::say('branch_board.sheet.apartment', ['value' => $address['apartment']]) : null,
                    ])),
                    $address['directions'] ?? null,
                ], fn (mixed $line): bool => is_string($line) && $line !== ''))
                : [],
            'vehicle' => $order->type === OrderType::DriveThru && $vehicle !== []
                ? trim(implode(' · ', array_filter([
                    $vehicle['plate'],
                    $vehicle['color'],
                    $vehicle['make'],
                    $order->lane !== null ? ($lanes[$order->lane - 1] ?? BranchBoard::say('orders.drive_thru.lane', ['number' => $order->lane])) : null,
                ])))
                : null,
            'driver' => $order->driver->name ?? null,
            'notes' => $order->notes,
            'items' => $order->items->map(fn (OrderItem $item): array => [
                'quantity' => $item->quantity,
                'name' => $name($item->name_en, $item->name_ar),
                'options' => $item->options->map(fn (OrderItemOption $o): string => $name($o->name_en, $o->name_ar))->implode(' · '),
                'notes' => $item->notes,
                'total' => $money($item->line_total),
            ])->all(),
            'subtotal' => $money($order->subtotal),
            'delivery_fee' => $order->delivery_fee > 0 ? $money($order->delivery_fee) : null,
            'discount' => $order->discount > 0 ? '− '.$money($order->discount) : null,
            'total' => $money($order->total),
            'payment' => __('branch_board.payment.'.$order->payment_method->value).' · '.__('branch_board.payment_status.'.$order->payment_status->value),
            'timeline' => $order->events
                ->filter(fn (OrderEvent $event): bool => $event->type === 'status')
                ->map(fn (OrderEvent $event): array => [
                    'label' => $order->statusLabel($event->to_status),
                    'time' => $event->created_at->setTimezone($timezone)->format('H:i'),
                    'by' => isset($managers[$event->id])
                        ? BranchBoard::say('branch_board.actors.manager', ['name' => $managers[$event->id]])
                        : __('branch_board.actors.'.$event->actor_type->value),
                ])
                ->values()
                ->all(),
        ];
    }

    /**
     * Who set a status by hand (ManualStatus): event id => name.
     *
     * @return array<int, string>
     */
    private static function managers(Order $order): array
    {
        $byHand = $order->events->filter(fn (OrderEvent $e): bool => ($e->meta['manual'] ?? false) === true && $e->actor_id !== null);
        if ($byHand->isEmpty()) {
            return [];
        }
        $names = User::query()->whereKey($byHand->pluck('actor_id')->unique()->all())->pluck('name', 'id');

        $managers = [];
        foreach ($byHand as $event) {
            $name = $names->get((int) $event->actor_id);
            if (is_string($name)) {
                $managers[$event->id] = $name;
            }
        }

        return $managers;
    }
}
