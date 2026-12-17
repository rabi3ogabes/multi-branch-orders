<?php

namespace App\Domain\Marketing\Attribution;

use App\Domain\Marketing\Campaigns\CampaignTrigger;
use App\Domain\Marketing\Campaigns\SendOutcome;
use App\Domain\Marketing\Models\Broadcast;
use App\Domain\Marketing\Models\Campaign;
use App\Domain\Marketing\Models\CampaignConversion;
use App\Domain\Marketing\Models\CampaignMessage;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;

/**
 * The campaign funnel: sends → opens → orders → revenue, per trigger
 * campaign and per broadcast variant, for messages sent in a period (each
 * message's later opens and orders count toward the period it was sent in).
 * Orders exclude cancelled ones; revenue is delivered orders' totals.
 */
final class CampaignReport
{
    /**
     * @param  Builder<CampaignMessage>  $messages  the rows the viewer may see
     * @return array{
     *     totals: array{sends: int, opens: int, orders: int, revenue: int, open_rate: float, conversion_rate: float},
     *     rows: list<array{kind: string, id: int, name: string, trigger: string, variant: string|null, sends: int, opens: int, orders: int, revenue: int, open_rate: float, conversion_rate: float}>
     * }
     */
    public function build(Builder $messages, CarbonImmutable $from, CarbonImmutable $to): array
    {
        $base = $messages
            ->where('campaign_messages.outcome', SendOutcome::Sent->value)
            ->where('campaign_messages.sent_at', '>=', $from)
            ->where('campaign_messages.sent_at', '<', $to);

        $funnel = (clone $base)
            ->groupBy('campaign_messages.campaign_id', 'campaign_messages.broadcast_id', 'campaign_messages.variant', 'campaign_messages.trigger')
            ->selectRaw('campaign_messages.campaign_id, campaign_messages.broadcast_id, campaign_messages.variant, campaign_messages.trigger, count(*) as sends, '
                .'sum(case when campaign_messages.opened_at is not null then 1 else 0 end) as opens')
            ->toBase()
            ->get();

        $won = (clone $base)
            ->join('campaign_conversions', 'campaign_conversions.campaign_message_id', '=', 'campaign_messages.id')
            ->where('campaign_conversions.status', '!=', CampaignConversion::CANCELLED)
            ->groupBy('campaign_messages.campaign_id', 'campaign_messages.broadcast_id', 'campaign_messages.variant')
            ->selectRaw('campaign_messages.campaign_id, campaign_messages.broadcast_id, campaign_messages.variant, count(*) as orders, sum(campaign_conversions.revenue_minor) as revenue')
            ->toBase()
            ->get()
            ->keyBy(fn (object $row) => self::key($row));

        $campaignNames = Campaign::query()->whereIn('id', $funnel->pluck('campaign_id')->filter()->unique()->all())->pluck('name', 'id');
        $broadcastNames = Broadcast::query()->whereIn('id', $funnel->pluck('broadcast_id')->filter()->unique()->all())->pluck('name', 'id');

        $rows = [];
        foreach ($funnel as $row) {
            $orders = $won->get(self::key($row));
            $isBroadcast = $row->broadcast_id !== null;
            $id = (int) ($isBroadcast ? $row->broadcast_id : $row->campaign_id);
            $trigger = CampaignTrigger::tryFrom((string) $row->trigger);

            $sends = (int) $row->sends;
            $opens = (int) $row->opens;
            $orderCount = (int) ($orders->orders ?? 0);
            $name = (string) ($isBroadcast ? $broadcastNames->get($id) : $campaignNames->get($id));

            $rows[] = [
                'kind' => $isBroadcast ? 'broadcast' : 'campaign',
                'id' => $id,
                'name' => $name !== '' ? $name : ($trigger !== null ? __('marketing.triggers.'.$trigger->value) : (string) $row->trigger),
                'trigger' => (string) $row->trigger,
                'variant' => $row->variant === null ? null : (string) $row->variant,
                'sends' => $sends,
                'opens' => $opens,
                'orders' => $orderCount,
                'revenue' => (int) ($orders->revenue ?? 0),
                'open_rate' => self::rate($opens, $sends),
                'conversion_rate' => self::rate($orderCount, $sends),
            ];
        }

        usort($rows, fn (array $a, array $b) => [$a['kind'], $a['name'], $a['variant'] ?? ''] <=> [$b['kind'], $b['name'], $b['variant'] ?? '']);

        $sends = (int) array_sum(array_column($rows, 'sends'));
        $opens = (int) array_sum(array_column($rows, 'opens'));
        $orders = (int) array_sum(array_column($rows, 'orders'));

        return [
            'totals' => [
                'sends' => $sends,
                'opens' => $opens,
                'orders' => $orders,
                'revenue' => (int) array_sum(array_column($rows, 'revenue')),
                'open_rate' => self::rate($opens, $sends),
                'conversion_rate' => self::rate($orders, $sends),
            ],
            'rows' => $rows,
        ];
    }

    /** Percent of sends, one decimal. */
    private static function rate(int $part, int $sends): float
    {
        return $sends > 0 ? round($part * 100 / $sends, 1) : 0.0;
    }

    private static function key(object $row): string
    {
        return ($row->campaign_id ?? '-').'|'.($row->broadcast_id ?? '-').'|'.($row->variant ?? '-');
    }
}
