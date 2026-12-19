<?php

namespace App\Filament\Pages;

use App\Domain\Analytics\Reports\Export\ReportExporter;
use App\Domain\Analytics\Reports\Kpis;
use App\Domain\Analytics\Reports\ReportAccess;
use App\Domain\Analytics\Reports\ReportCatalog;
use App\Domain\Analytics\Reports\ReportFilter;
use App\Domain\Analytics\Reports\Support\Column;
use App\Domain\Analytics\Reports\Support\ColumnType;
use App\Domain\Analytics\Reports\Support\Names;
use App\Domain\Analytics\Reports\Support\ReportResult;
use App\Domain\Branches\Models\Company;
use App\Domain\Orders\Enums\OrderChannel;
use App\Domain\Orders\Enums\OrderType;
use App\Filament\Navigation\AdminNavigationGroup;
use App\Filament\Support\Money;
use App\Models\User;
use BackedEnum;
use Carbon\CarbonImmutable;
use Filament\Actions\Action;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Url;
use Symfony\Component\HttpFoundation\StreamedResponse;
use UnitEnum;

/**
 * Reports: one filter bar (date presets or a custom local-date range,
 * brand, branch, channel, order type), a switcher across every report of
 * the catalog, headline cards with the change against the previous period,
 * a chart and the table, and CSV / XLSX exports of the report on screen.
 *
 * The filter lives in the URL (?report=…&from=…&to=…&brand=…&branch=…), so
 * a link (the daily summary's, for one) opens a branch's day directly.
 * Scope: HQ the company; brand managers their brands; branch managers
 * their branches (ReportAccess). Out-of-scope ids in the URL are ignored.
 */
class Reports extends Page
{
    protected static string|UnitEnum|null $navigationGroup = AdminNavigationGroup::Insights;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedChartBar;

    protected static ?string $slug = 'reports';

    protected static ?int $navigationSort = 1;

    protected string $view = 'filament.pages.reports';

    public const PRESETS = ['today', 'yesterday', '7d', '30d', 'this_month', 'last_month'];

    #[Url]
    public string $report = ReportCatalog::DEFAULT;

    #[Url]
    public string $from = '';

    #[Url]
    public string $to = '';

    /** Brand id, '' for every brand in scope. */
    #[Url]
    public string $brand = '';

    /** Branch id, '' for every branch in scope. */
    #[Url]
    public string $branch = '';

    #[Url]
    public string $channel = '';

    #[Url]
    public string $type = '';

    private ?ReportResult $built = null;

    private ?string $builtFor = null;

    public static function canAccess(): bool
    {
        $user = auth()->user();
        $panel = filament()->getPanel('admin');

        return $user instanceof User && $panel !== null && $user->canAccessPanel($panel) && ReportAccess::canView($user);
    }

    public static function getNavigationLabel(): string
    {
        return __('reports.page.nav');
    }

    public function getTitle(): string|Htmlable
    {
        return __('reports.page.title');
    }

    public function getSubheading(): string|Htmlable|null
    {
        return __('reports.page.subheading');
    }

    public function mount(): void
    {
        if (! ReportCatalog::has($this->report)) {
            $this->report = ReportCatalog::DEFAULT;
        }
        if ($this->from === '' || $this->to === '') {
            $this->preset('7d');
        }
        $this->normaliseScope();
    }

    public function preset(string $preset): void
    {
        $today = CarbonImmutable::now($this->timezone())->startOfDay();
        [$from, $to] = match ($preset) {
            'today' => [$today, $today],
            'yesterday' => [$today->subDay(), $today->subDay()],
            '30d' => [$today->subDays(29), $today],
            'this_month' => [$today->startOfMonth(), $today],
            'last_month' => [$today->subMonthNoOverflow()->startOfMonth(), $today->subMonthNoOverflow()->endOfMonth()->startOfDay()],
            default => [$today->subDays(6), $today],
        };
        $this->from = $from->toDateString();
        $this->to = $to->toDateString();
    }

    public function activePreset(): ?string
    {
        $from = $this->from;
        $to = $this->to;
        foreach (self::PRESETS as $preset) {
            $this->preset($preset);
            $match = $this->from === $from && $this->to === $to;
            $this->from = $from;
            $this->to = $to;
            if ($match) {
                return $preset;
            }
        }

        return null;
    }

    public function showReport(string $key): void
    {
        $this->report = ReportCatalog::has($key) ? $key : ReportCatalog::DEFAULT;
    }

    public function updatedBrand(): void
    {
        $this->branch = '';
        $this->normaliseScope();
    }

    public function updatedBranch(): void
    {
        $this->normaliseScope();
    }

    /** The filter for what is on screen, within the user's scope. */
    public function filter(): ReportFilter
    {
        $user = $this->user();
        $filter = app(ReportAccess::class)->filterFor($user, $this->from, $this->to, $this->brandId(), $this->branchId());

        return $filter->withChannelAndType(OrderChannel::tryFrom($this->channel), OrderType::tryFrom($this->type));
    }

    public function result(): ReportResult
    {
        $filter = $this->filter();
        $signature = $this->report.'#'.$filter->signature().'#'.app()->getLocale();
        if ($this->built === null || $this->builtFor !== $signature) {
            $this->built = app(ReportCatalog::class)->build($this->report, $filter);
            $this->builtFor = $signature;
        }

        return $this->built;
    }

    /**
     * Headline cards with the change against the previous period of the same length.
     *
     * @return list<array{key: string, value: string, delta: float|null, good: bool|null}>
     */
    public function cards(): array
    {
        $filter = $this->filter();
        $kpis = app(Kpis::class);
        $now = $kpis->measure($filter, customers: false, marketing: false);
        $before = $kpis->measure($filter->previous(), customers: false, marketing: false);
        $change = fn (int|float|null $a, int|float|null $b) => $a === null || $b === null || (float) $b === 0.0 ? null : round(($a - $b) * 100 / $b, 1);
        $money = fn (int $minor) => Money::formatIn($minor, $filter->currency);

        return [
            ['key' => 'revenue', 'value' => $money($now['revenue']), 'delta' => $change($now['revenue'], $before['revenue']), 'good' => true],
            ['key' => 'orders', 'value' => number_format($now['orders']), 'delta' => $change($now['orders'], $before['orders']), 'good' => true],
            ['key' => 'aov', 'value' => $money($now['aov']), 'delta' => $change($now['aov'], $before['aov']), 'good' => true],
            ['key' => 'on_time', 'value' => $now['on_time'] === null ? '—' : number_format($now['on_time'], 1).'%', 'delta' => $change($now['on_time'], $before['on_time']), 'good' => true],
            ['key' => 'cancel_rate', 'value' => $now['cancel_rate'] === null ? '—' : number_format($now['cancel_rate'], 1).'%', 'delta' => $change($now['cancel_rate'], $before['cancel_rate']), 'good' => false],
            ['key' => 'rating', 'value' => $now['rating'] === null ? '—' : number_format($now['rating'], 2).' ★', 'delta' => $change($now['rating'], $before['rating']), 'good' => true],
        ];
    }

    /**
     * Bars for the chart: the label and value columns of the report, largest first, top 12.
     *
     * @return list<array{label: string, value: float, display: string, width: float}>
     */
    public function bars(): array
    {
        $result = $this->result();
        if ($result->chart === null || $result->rows === []) {
            return [];
        }

        $column = null;
        foreach ($result->columns as $candidate) {
            if ($candidate->key === $result->chart['value']) {
                $column = $candidate;
            }
        }
        if ($column === null) {
            return [];
        }

        $ordered = in_array($result->key, ['sales_hour', 'sales_weekday', 'cohorts'], true);
        $bars = [];
        foreach ($result->rows as $row) {
            $value = (float) ($row[$column->key] ?? 0);
            $bars[] = ['label' => (string) ($row[$result->chart['label']] ?? ''), 'value' => $value, 'display' => $this->display($column, $row[$column->key] ?? null, $result->currency)];
        }
        if (! $ordered) {
            usort($bars, fn (array $a, array $b) => $b['value'] <=> $a['value']);
            $bars = array_slice($bars, 0, 12);
        }

        $max = max([0.0, ...array_map(fn (array $bar) => $bar['value'], $bars)]);

        return array_map(fn (array $bar) => [...$bar, 'width' => $max > 0 ? round(max(0, $bar['value']) * 100 / $max, 1) : 0.0], $bars);
    }

    public function display(Column $column, int|float|string|null $value, string $currency): string
    {
        if ($value === null || $value === '') {
            return '—';
        }

        return match ($column->type) {
            ColumnType::Money => Money::formatIn((int) $value, $currency),
            ColumnType::Integer => number_format((int) $value),
            ColumnType::Percent => number_format((float) $value, 1).'%',
            ColumnType::Minutes => number_format((float) $value, 1),
            ColumnType::Decimal => rtrim(rtrim(number_format((float) $value, 2), '0'), '.'),
            ColumnType::Text => (string) $value,
        };
    }

    /** @return array<int, string> */
    public function brandOptions(): array
    {
        return Names::brands(app(ReportAccess::class)->allowed($this->user())['brands']);
    }

    /** @return array<int, string> */
    public function branchOptions(): array
    {
        $branches = app(ReportAccess::class)->allowed($this->user())['branches'];
        if ($this->brandId() !== null) {
            $inBrand = array_map('intval', DB::table('branches')->where('brand_id', $this->brandId())->pluck('id')->all());
            $branches = array_values(array_intersect($branches, $inBrand));
        }

        return Names::branches($branches);
    }

    /** @return array<string, string> */
    public function channelOptions(): array
    {
        $options = [];
        foreach (OrderChannel::cases() as $channel) {
            $options[$channel->value] = Names::code('channels', $channel->value);
        }

        return $options;
    }

    /** @return array<string, string> */
    public function typeOptions(): array
    {
        $options = [];
        foreach (OrderType::cases() as $type) {
            $options[$type->value] = Names::code('types', $type->value);
        }

        return $options;
    }

    /** @return list<Action> */
    protected function getHeaderActions(): array
    {
        return [
            Action::make('exportCsv')
                ->label(__('reports.page.export_csv'))
                ->icon(Heroicon::OutlinedDocumentArrowDown)
                ->color('gray')
                ->action(fn (): StreamedResponse => $this->export('csv')),
            Action::make('exportXlsx')
                ->label(__('reports.page.export_xlsx'))
                ->icon(Heroicon::OutlinedTableCells)
                ->action(fn (): StreamedResponse => $this->export('xlsx')),
        ];
    }

    public function export(string $format): StreamedResponse
    {
        return app(ReportExporter::class)->download($this->result(), $format);
    }

    public function timezone(): string
    {
        $timezone = Company::query()->whereKey($this->user()->company_id)->value('timezone');

        return is_string($timezone) && $timezone !== '' ? $timezone : (string) config('app.timezone', 'UTC');
    }

    /** Drops a brand or branch the user may not see, and a branch outside the chosen brand. */
    private function normaliseScope(): void
    {
        $allowed = app(ReportAccess::class)->allowed($this->user());
        $brand = $this->brandId();
        $branch = $this->branchId();
        if ($brand === null || ! in_array($brand, $allowed['brands'], true)) {
            $this->brand = '';
            $brand = null;
        }
        if ($branch === null || ! in_array($branch, $allowed['branches'], true)) {
            $this->branch = '';
        } elseif ($brand !== null && (int) DB::table('branches')->where('id', $branch)->value('brand_id') !== $brand) {
            $this->branch = '';
        }
        if (OrderChannel::tryFrom($this->channel) === null) {
            $this->channel = '';
        }
        if (OrderType::tryFrom($this->type) === null) {
            $this->type = '';
        }
    }

    public function brandId(): ?int
    {
        return ctype_digit($this->brand) ? (int) $this->brand : null;
    }

    public function branchId(): ?int
    {
        return ctype_digit($this->branch) ? (int) $this->branch : null;
    }

    private function user(): User
    {
        $user = auth()->user();
        abort_unless($user instanceof User, 403);

        return $user;
    }
}
