<?php

namespace App\Domain\Notifications\Reports;

use App\Domain\Notifications\Enums\DeliveryStatus;
use App\Domain\Notifications\Enums\MessageCategory;
use App\Domain\Notifications\Enums\NotificationChannel;
use App\Domain\Notifications\Models\NotificationLog;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;

/**
 * What notifications cost over a period: totals, per channel, WhatsApp per
 * pricing category (service-window replies show their ~0), and per UTC day.
 * Money in integer minor units. "Sent" counts every send that left the
 * platform (sent, delivered, read).
 */
final class NotificationCostReport
{
    /**
     * @param  Builder<NotificationLog>  $visible  rows the viewer may see
     * @return array{
     *     currency: string,
     *     totals: array{cost: int, sent: int, free: int, window_cost: int},
     *     channels: list<array{channel: string, sent: int, failed: int, skipped: int, cost: int}>,
     *     categories: list<array{category: string, sent: int, cost: int}>,
     *     days: list<array{day: string, sent: int, cost: int}>
     * }
     */
    public function build(Builder $visible, CarbonImmutable $from, CarbonImmutable $to): array
    {
        $base = fn () => (clone $visible)->where('created_at', '>=', $from)->where('created_at', '<', $to);
        $sentStatuses = [DeliveryStatus::Sent->value, DeliveryStatus::Delivered->value, DeliveryStatus::Read->value];

        $byChannel = $base()
            ->selectRaw('channel, status, count(*) as n, coalesce(sum(cost_minor), 0) as cost')
            ->groupBy('channel', 'status')
            ->toBase()->get();

        $channels = [];
        foreach (NotificationChannel::cases() as $channel) {
            $rows = $byChannel->where('channel', $channel->value);
            $channels[] = [
                'channel' => $channel->value,
                'sent' => (int) $rows->whereIn('status', $sentStatuses)->sum('n'),
                'failed' => (int) $rows->where('status', DeliveryStatus::Failed->value)->sum('n'),
                'skipped' => (int) $rows->where('status', DeliveryStatus::Skipped->value)->sum('n'),
                'cost' => (int) $rows->sum('cost'),
            ];
        }

        $byCategory = $base()
            ->where('channel', NotificationChannel::WhatsApp->value)
            ->whereIn('status', $sentStatuses)
            ->selectRaw('category, count(*) as n, coalesce(sum(cost_minor), 0) as cost')
            ->groupBy('category')
            ->toBase()->get()->keyBy('category');

        $categories = [];
        foreach (MessageCategory::cases() as $category) {
            $row = $byCategory->get($category->value);
            $categories[] = [
                'category' => $category->value,
                'sent' => (int) ($row->n ?? 0),
                'cost' => (int) ($row->cost ?? 0),
            ];
        }

        $days = array_values($base()
            ->whereIn('status', $sentStatuses)
            ->selectRaw('date(created_at) as day, count(*) as n, coalesce(sum(cost_minor), 0) as cost')
            ->groupByRaw('date(created_at)')
            ->orderByRaw('date(created_at) desc')
            ->toBase()->get()
            ->map(fn (object $row): array => [
                'day' => substr((string) $row->day, 0, 10),
                'sent' => (int) $row->n,
                'cost' => (int) $row->cost,
            ])->all());

        $sent = array_sum(array_column($channels, 'sent'));
        $cost = array_sum(array_column($channels, 'cost'));
        $free = (int) $base()->whereIn('status', $sentStatuses)->where('cost_minor', 0)->count();
        $windowCost = (int) $base()
            ->where('channel', NotificationChannel::WhatsApp->value)
            ->where('category', MessageCategory::Service->value)
            ->sum('cost_minor');

        return [
            'currency' => (string) config('whatsapp.currency', config('platform.currency')),
            'totals' => ['cost' => $cost, 'sent' => $sent, 'free' => $free, 'window_cost' => $windowCost],
            'channels' => $channels,
            'categories' => $categories,
            'days' => $days,
        ];
    }
}
