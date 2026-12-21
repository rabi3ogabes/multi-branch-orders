<?php

namespace App\Domain\Marketing\Triggers;

use App\Domain\Customers\Models\Customer;
use App\Domain\Loyalty\Enums\LedgerType;
use App\Domain\Loyalty\Enums\Tier;
use App\Domain\Loyalty\LoyaltyService;
use App\Domain\Loyalty\LoyaltySettings;
use App\Domain\Loyalty\Models\LoyaltyEntry;
use App\Domain\Marketing\Campaigns\CampaignTrigger;
use App\Domain\Marketing\Campaigns\SendOutcome;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Birthday: on the customer's birthday, from `send_at` in their local time
 * (CustomerClock), `bonus_points` × their tier multiplier go into the
 * wallet (a birthday_bonus ledger row, once a year, when loyalty is on) and
 * a message tells them (dedupe "birthday:{year}"). 29 February birthdays
 * are celebrated on the 28th in other years. Company-wide campaign (no
 * brand).
 *
 * The birthday treat is the campaign's reward: a personal single-use coupon
 * (reason "birthday", e.g. 20% off for 7 days), issued with the message and
 * shown in the app's wallet. Once a year, like the points: the attempt is
 * settled under "birthday:{year}" whatever the outcome.
 *
 * Copy: the default text when points went in and no coupon; "reward" with
 * points and a coupon; "treat" with a coupon only (loyalty off or no bonus
 * points); "wishes" with neither. Words HQ wrote for the campaign win.
 *
 * Vars: name, points (+ coupon vars when the campaign has a reward). Link /wallet.
 */
final class BirthdayTrigger implements Trigger
{
    public function __construct(
        private readonly TriggerDelivery $delivery,
        private readonly LoyaltyService $loyalty,
        private readonly CustomerClock $clock,
    ) {}

    public function run(?CarbonImmutable $now = null): int
    {
        $now ??= CarbonImmutable::now();
        $this->delivery->fresh();
        $sent = 0;

        // Any time zone is within a day of UTC: look at yesterday, today and tomorrow.
        $days = [$now->subDay(), $now, $now->addDay()];

        Customer::query()
            ->with('user')
            ->whereNotNull('birthday')
            ->where(function ($q) use ($days) {
                foreach ($days as $day) {
                    $q->orWhere(fn ($d) => $d->whereMonth('birthday', $day->month)->whereDay('birthday', $day->day));
                }
                $q->orWhere(fn ($d) => $d->whereMonth('birthday', 2)->whereDay('birthday', 29)); // celebrated on the 28th in other years
            })
            ->chunkById(500, function ($customers) use ($now, &$sent) {
                foreach ($customers as $customer) {
                    /** @var Customer $customer */
                    if ($this->handle($customer, $now)) {
                        $sent++;
                    }
                }
            });

        return $sent;
    }

    private function handle(Customer $customer, CarbonImmutable $now): bool
    {
        $companyId = $customer->homeCompanyId();
        if ($companyId === null || $customer->birthday === null) {
            return false;
        }

        $local = $now->setTimezone($this->clock->timezone($customer));
        if (! self::isBirthday($customer->birthday, $local)) {
            return false;
        }

        $dedupe = 'birthday:'.$local->year;
        if ($this->delivery->settled(CampaignTrigger::Birthday, $customer->id, $dedupe)) {
            return false;
        }

        $campaign = $this->delivery->campaign(CampaignTrigger::Birthday, $companyId);
        if ($campaign === null) {
            return false;
        }

        $sendAt = (string) ($campaign->params['send_at'] ?? '10:00');
        if (preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $sendAt) !== 1) {
            $sendAt = '10:00';
        }
        if ($local->format('H:i') < $sendAt) {
            return false;
        }

        $points = $this->award($customer, $companyId, max(0, (int) ($campaign->params['bonus_points'] ?? 0)), $dedupe);

        $outcome = $this->delivery->deliver(
            campaign: $campaign,
            customer: $customer->refresh()->loadMissing('user'),
            dedupeKey: $dedupe,
            vars: ['points' => $points],
            link: '/wallet',
            reward: $campaign->reward,
            variants: self::variants($campaign->reward !== null, $points > 0),
            now: $now,
        );

        return $outcome === SendOutcome::Sent;
    }

    /**
     * The birthday points, once a year (the ledger note marks the year).
     *
     * @return int points the customer got this year
     */
    private function award(Customer $customer, int $companyId, int $bonus, string $note): int
    {
        $settings = LoyaltySettings::forCompany($companyId);
        if (! $settings->enabled || $bonus <= 0) {
            return 0;
        }

        return DB::transaction(function () use ($customer, $companyId, $bonus, $note, $settings) {
            $locked = $this->loyalty->lock($customer);
            $existing = LoyaltyEntry::query()->where('customer_id', $customer->id)
                ->where('type', LedgerType::BirthdayBonus)->where('note', $note)->value('points');
            if ($existing !== null) {
                return (int) $existing;
            }

            $points = intdiv($bonus * $settings->multiplierFor(Tier::of($locked->tier)), 100);

            return $this->loyalty->append($locked, $companyId, null, LedgerType::BirthdayBonus, $points, $note)->points ?? 0;
        });
    }

    /** @return list<string> the copy variants to try, in order */
    public static function variants(bool $coupon, bool $points): array
    {
        return match (true) {
            $coupon && $points => ['reward'],
            $coupon => ['treat', 'reward'],
            $points => [],
            default => ['wishes'],
        };
    }

    public static function isBirthday(CarbonImmutable $birthday, CarbonImmutable $local): bool
    {
        if ($birthday->month === 2 && $birthday->day === 29 && ! $local->isLeapYear()) {
            return $local->month === 2 && $local->day === 28;
        }

        return $birthday->month === $local->month && $birthday->day === $local->day;
    }
}
