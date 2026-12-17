<?php

namespace App\Domain\Loyalty;

use App\Domain\Customers\Models\Customer;
use App\Domain\Loyalty\Enums\LedgerType;
use App\Domain\Loyalty\Models\LoyaltyEntry;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Points expire `loyalty.points_expire_months` after they were credited
 * (0 = never), first in, first out.
 *
 * Every positive ledger row is a credit dated by its created_at; every
 * negative row (spent, reversed, expired) is a debit that, FIFO, consumes
 * the oldest credits first. So the unspent part of the credits older than
 * the cut-off is max(0, old credits − all debits), and expiring it is one
 * `expire` row. Expire rows are debits themselves, so running again the
 * same night writes nothing.
 */
final class PointsExpiry
{
    /** The wallet shows a batch this many days before it goes. */
    public const NOTICE_DAYS = 30;

    public function __construct(private readonly LoyaltyService $loyalty) {}

    /**
     * Nightly: expire what is due for every customer holding points.
     *
     * @return int points expired in total
     */
    public function run(?CarbonImmutable $now = null): int
    {
        $now ??= CarbonImmutable::now();
        $total = 0;

        Customer::query()->where('points', '>', 0)->chunkById(500, function ($customers) use ($now, &$total) {
            foreach ($customers as $customer) {
                /** @var Customer $customer */
                $entry = $this->expire($customer, $now);
                $total += $entry === null ? 0 : -$entry->points;
            }
        });

        return $total;
    }

    /** Expire one customer's due points (null when nothing is due). */
    public function expire(Customer $customer, ?CarbonImmutable $now = null): ?LoyaltyEntry
    {
        $now ??= CarbonImmutable::now();
        $companyId = $customer->homeCompanyId();
        $months = LoyaltySettings::forCompany($companyId)->expiryMonths;
        if ($months <= 0 || $companyId === null) {
            return null;
        }

        return DB::transaction(function () use ($customer, $now, $months, $companyId) {
            $locked = $this->loyalty->lock($customer);
            $due = $this->due($locked, $months, $now);
            if ($due <= 0) {
                return null;
            }

            $entry = $this->loyalty->append($locked, $companyId, null, LedgerType::Expire, -$due, null);
            $customer->setRawAttributes($locked->getAttributes(), true);

            return $entry;
        });
    }

    /** Points whose expiry date has passed and that are still unspent. */
    public function due(Customer $customer, int $months, CarbonImmutable $now): int
    {
        $cutoff = $now->subMonthsNoOverflow($months);
        $old = (int) LoyaltyEntry::query()->where('customer_id', $customer->id)
            ->where('points', '>', 0)->where('created_at', '<=', $cutoff)->sum('points');
        if ($old <= 0) {
            return 0;
        }

        return min($customer->points, max(0, $old - $this->debits($customer)));
    }

    /**
     * Unspent credits with their expiry dates, soonest first.
     *
     * @return list<array{points: int, at: CarbonImmutable}>
     */
    public function batches(Customer $customer, int $months): array
    {
        if ($months <= 0 || $customer->points <= 0) {
            return [];
        }

        $consumed = $this->debits($customer);
        $batches = [];
        $credits = LoyaltyEntry::query()->where('customer_id', $customer->id)->where('points', '>', 0)
            ->orderBy('created_at')->orderBy('id')->get(['id', 'points', 'created_at']);

        foreach ($credits as $credit) {
            $left = $credit->points - min($consumed, $credit->points);
            $consumed = max(0, $consumed - $credit->points);
            if ($left > 0 && $credit->created_at !== null) {
                $batches[] = ['points' => $left, 'at' => $credit->created_at->addMonthsNoOverflow($months)];
            }
        }

        return $batches;
    }

    /**
     * The next batch to expire within `$withinDays` (all of its points that
     * expire the same day), or null.
     *
     * @return array{points: int, at: CarbonImmutable}|null
     */
    public function next(Customer $customer, ?CarbonImmutable $now = null, int $withinDays = self::NOTICE_DAYS): ?array
    {
        $now ??= CarbonImmutable::now();
        $months = LoyaltySettings::forCompany($customer->homeCompanyId())->expiryMonths;

        $upcoming = array_values(array_filter($this->batches($customer, $months), fn (array $b) => $b['at']->greaterThan($now)));
        if ($upcoming === [] || $upcoming[0]['at']->greaterThan($now->addDays($withinDays))) {
            return null;
        }

        $day = $upcoming[0]['at']->toDateString();
        $points = array_sum(array_map(fn (array $b) => $b['at']->toDateString() === $day ? $b['points'] : 0, $upcoming));

        return ['points' => min($points, $customer->points), 'at' => $upcoming[0]['at']];
    }

    private function debits(Customer $customer): int
    {
        return (int) -LoyaltyEntry::query()->where('customer_id', $customer->id)->where('points', '<', 0)->sum('points');
    }
}
