<?php

namespace App\Domain\Analytics\Reports;

use App\Domain\Analytics\Reports\Support\Column;
use App\Domain\Analytics\Reports\Support\Names;
use App\Domain\Analytics\Reports\Support\ReportResult;
use App\Domain\Analytics\Reports\Support\Stats;
use App\Domain\Marketing\Attribution\CampaignReport;
use App\Domain\Marketing\Campaigns\SendOutcome;
use App\Domain\Marketing\Models\CampaignConversion;
use App\Domain\Marketing\Models\CampaignMessage;
use Illuminate\Database\Eloquent\Builder;

/**
 * Return on marketing, per trigger campaign and broadcast variant, for
 * messages SENT in range (company timezone). Sends, opens, orders and
 * revenue come from the Phase 7 attribution (CampaignReport): orders are
 * attributed orders not cancelled; revenue is the delivered ones' totals.
 *
 * - messaging cost: the messages' `cost_minor` (the sum of their
 *   notification_logs costs: paid WhatsApp templates; push and free-window
 *   messages cost 0);
 * - discount given: coupon discount on the attributed DELIVERED orders
 *   (`discount` − `points_discount`, so loyalty points are not charged to
 *   marketing);
 * - cost = messaging cost + discount given;
 * - ROI = (revenue − cost) ÷ cost, in percent; empty when nothing was spent;
 * - cost per order = cost ÷ orders.
 *
 * Scope: the whole company includes company-wide campaigns; brands in scope
 * add their own; a hand-picked set of branches keeps the messages sent for
 * those branches.
 */
final class CampaignRoi implements Report
{
    public function __construct(private readonly CampaignReport $funnel) {}

    public function key(): string
    {
        return 'campaign_roi';
    }

    public function build(ReportFilter $filter): ReportResult
    {
        $from = $filter->start($filter->timezone)->utc();
        $to = $filter->end($filter->timezone)->utc();
        $funnel = $this->funnel->build($this->messages($filter), $from, $to);

        $sent = fn () => $this->messages($filter)
            ->where('campaign_messages.outcome', SendOutcome::Sent->value)
            ->where('campaign_messages.sent_at', '>=', $from)
            ->where('campaign_messages.sent_at', '<', $to);

        $costs = $sent()
            ->groupBy('campaign_messages.campaign_id', 'campaign_messages.broadcast_id', 'campaign_messages.variant')
            ->selectRaw('campaign_messages.campaign_id, campaign_messages.broadcast_id, campaign_messages.variant, sum(campaign_messages.cost_minor) as cost')
            ->toBase()->get()->keyBy(fn (object $row) => self::rowKey($row->campaign_id, $row->broadcast_id, $row->variant));

        $discounts = $sent()
            ->join('campaign_conversions', 'campaign_conversions.campaign_message_id', '=', 'campaign_messages.id')
            ->join('orders', 'orders.id', '=', 'campaign_conversions.order_id')
            ->where('campaign_conversions.status', CampaignConversion::DELIVERED)
            ->groupBy('campaign_messages.campaign_id', 'campaign_messages.broadcast_id', 'campaign_messages.variant')
            ->selectRaw('campaign_messages.campaign_id, campaign_messages.broadcast_id, campaign_messages.variant, sum(orders.discount - orders.points_discount) as discount')
            ->toBase()->get()->keyBy(fn (object $row) => self::rowKey($row->campaign_id, $row->broadcast_id, $row->variant));

        $rows = [];
        foreach ($funnel['rows'] as $row) {
            $key = $row['kind'] === 'broadcast' ? self::rowKey(null, $row['id'], $row['variant']) : self::rowKey($row['id'], null, $row['variant']);
            $messaging = (int) ($costs->get($key)->cost ?? 0);
            $discount = max(0, (int) ($discounts->get($key)->discount ?? 0));
            $rows[] = [
                'kind' => __('reports.campaign_kinds.'.$row['kind']),
                'campaign' => $row['name'],
                'variant' => $row['variant'],
                'sends' => $row['sends'],
                'opens' => $row['opens'],
                'open_rate' => $row['open_rate'],
                'orders' => $row['orders'],
                'conversion_rate' => $row['conversion_rate'],
                'revenue' => $row['revenue'],
                'messaging_cost' => $messaging,
                'discount_given' => $discount,
                'cost' => $messaging + $discount,
                'roi' => self::roi($row['revenue'], $messaging + $discount),
                'cost_per_order' => $row['orders'] > 0 ? Stats::perUnit($messaging + $discount, $row['orders']) : null,
            ];
        }

        $sum = fn (string $key) => (int) array_sum(array_column($rows, $key));
        $orders = $sum('orders');
        $cost = $sum('cost');

        return new ReportResult(
            key: $this->key(),
            filter: $filter,
            columns: [
                Column::text('kind'), Column::text('campaign'), Column::text('variant'),
                Column::int('sends'), Column::int('opens'), Column::percent('open_rate'),
                Column::int('orders'), Column::percent('conversion_rate'), Column::money('revenue'),
                Column::money('messaging_cost'), Column::money('discount_given'), Column::money('cost'),
                Column::percent('roi'), Column::money('cost_per_order'),
            ],
            rows: $rows,
            totals: [
                'kind' => Names::total(), 'campaign' => null, 'variant' => null,
                'sends' => $sum('sends'), 'opens' => $sum('opens'), 'open_rate' => $funnel['totals']['open_rate'],
                'orders' => $orders, 'conversion_rate' => $funnel['totals']['conversion_rate'], 'revenue' => $sum('revenue'),
                'messaging_cost' => $sum('messaging_cost'), 'discount_given' => $sum('discount_given'), 'cost' => $cost,
                'roi' => self::roi($sum('revenue'), $cost), 'cost_per_order' => $orders > 0 ? Stats::perUnit($cost, $orders) : null,
            ],
            currency: $filter->currency,
            chart: ['label' => 'campaign', 'value' => 'revenue'],
        );
    }

    /**
     * The campaign messages the filter covers.
     *
     * @return Builder<CampaignMessage>
     */
    public function messages(ReportFilter $filter): Builder
    {
        $query = CampaignMessage::query()->withoutGlobalScopes()->where('campaign_messages.company_id', $filter->companyId);

        return match (true) {
            $filter->wholeCompany => $query,
            $filter->wholeBrands => $query->whereIn('campaign_messages.brand_id', $filter->brandIds === [] ? [0] : $filter->brandIds),
            default => $query->whereIn('campaign_messages.branch_id', $filter->branchIds === [] ? [0] : $filter->branchIds),
        };
    }

    private static function roi(int $revenue, int $cost): ?float
    {
        return $cost > 0 ? round(($revenue - $cost) * 100 / $cost, 1) : null;
    }

    private static function rowKey(mixed $campaignId, mixed $broadcastId, mixed $variant): string
    {
        return ($campaignId === null ? '-' : (int) $campaignId).'|'.($broadcastId === null ? '-' : (int) $broadcastId).'|'.($variant ?? '-');
    }
}
