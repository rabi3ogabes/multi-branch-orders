<?php

namespace App\Filament\Pages;

use App\Domain\Branches\Models\Company;
use App\Domain\Marketing\Attribution\CampaignReport;
use App\Domain\Marketing\Campaigns\MarketingAccess;
use App\Domain\Marketing\Models\CampaignMessage;
use App\Domain\Marketing\Segments\SegmentQuery;
use App\Filament\Navigation\AdminNavigationGroup;
use App\Models\User;
use BackedEnum;
use Carbon\CarbonImmutable;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\Support\Htmlable;
use Throwable;
use UnitEnum;

/**
 * What marketing earns: sends → opens → orders → revenue per campaign and
 * broadcast variant over a date range (company timezone), with open and
 * conversion rates, plus how many customers sit in each segment. HQ sees the
 * company; a brand manager their brands.
 */
class CampaignDashboard extends Page
{
    protected static string|UnitEnum|null $navigationGroup = AdminNavigationGroup::Marketing;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedPresentationChartLine;

    protected static ?int $navigationSort = 1;

    protected string $view = 'filament.pages.campaign-dashboard';

    public const PRESETS = [7, 30, 90];

    public string $from = '';

    public string $to = '';

    public static function canAccess(): bool
    {
        $user = auth()->user();

        return $user instanceof User && MarketingAccess::canUse($user);
    }

    public static function getNavigationLabel(): string
    {
        return __('marketing.admin.nav.dashboard');
    }

    public function getTitle(): string|Htmlable
    {
        return __('marketing.admin.dashboard.title');
    }

    public function getSubheading(): string|Htmlable|null
    {
        return __('marketing.admin.dashboard.subheading');
    }

    public function mount(): void
    {
        $this->preset(30);
    }

    public function preset(int $days): void
    {
        $days = in_array($days, self::PRESETS, true) ? $days : 30;
        $today = CarbonImmutable::now($this->timezone())->startOfDay();
        $this->from = $today->subDays($days - 1)->toDateString();
        $this->to = $today->toDateString();
    }

    /** Which preset the current range matches, if any. */
    public function activePreset(): ?int
    {
        foreach (self::PRESETS as $days) {
            $today = CarbonImmutable::now($this->timezone())->startOfDay();
            if ($this->from === $today->subDays($days - 1)->toDateString() && $this->to === $today->toDateString()) {
                return $days;
            }
        }

        return null;
    }

    public function timezone(): string
    {
        $user = auth()->user();
        $companyId = $user instanceof User ? $user->company_id : null;
        $timezone = $companyId === null ? null : Company::query()->whereKey($companyId)->value('timezone');

        return is_string($timezone) && $timezone !== '' ? $timezone : (string) config('app.timezone', 'UTC');
    }

    public function currency(): string
    {
        $user = auth()->user();
        $companyId = $user instanceof User ? $user->company_id : null;
        $currency = $companyId === null ? null : Company::query()->whereKey($companyId)->value('currency');

        return is_string($currency) && $currency !== '' ? $currency : (string) config('platform.currency');
    }

    /**
     * The range in UTC: from the start of `from` to the end of `to`, company time.
     *
     * @return array{0: CarbonImmutable, 1: CarbonImmutable}
     */
    public function range(): array
    {
        $timezone = $this->timezone();

        try {
            $from = CarbonImmutable::createFromFormat('Y-m-d', $this->from, $timezone);
            $to = CarbonImmutable::createFromFormat('Y-m-d', $this->to, $timezone);
        } catch (Throwable) {
            $from = $to = null;
        }

        if (! $from instanceof CarbonImmutable || ! $to instanceof CarbonImmutable) {
            $this->preset(30);

            return $this->range();
        }

        [$from, $to] = $from->greaterThan($to) ? [$to, $from] : [$from, $to];

        return [$from->startOfDay()->utc(), $to->addDay()->startOfDay()->utc()];
    }

    /**
     * @return array{
     *     totals: array{sends: int, opens: int, orders: int, revenue: int, open_rate: float, conversion_rate: float},
     *     rows: list<array{kind: string, id: int, name: string, trigger: string, variant: string|null, sends: int, opens: int, orders: int, revenue: int, open_rate: float, conversion_rate: float}>
     * }
     */
    public function report(): array
    {
        $user = auth()->user();
        [$from, $to] = $this->range();
        $visible = MarketingAccess::scope(CampaignMessage::query(), $user instanceof User ? $user : null, companyRowsVisible: false);

        return app(CampaignReport::class)->build($visible, $from, $to);
    }

    /** @return array<string, int> */
    public function segments(): array
    {
        $user = auth()->user();
        if (! $user instanceof User || $user->company_id === null) {
            return [];
        }

        return app(SegmentQuery::class)->overview($user->company_id, MarketingAccess::brandIds($user));
    }
}
