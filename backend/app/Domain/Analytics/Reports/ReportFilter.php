<?php

namespace App\Domain\Analytics\Reports;

use App\Domain\Orders\Enums\OrderChannel;
use App\Domain\Orders\Enums\OrderType;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * What a report covers: one company, a set of brands and branches, an
 * inclusive range of LOCAL dates, and optionally one channel and one order
 * type. Brand and branch ids are always concrete (resolved and permission
 * checked by ReportAccess or the factories below), so reports filter with
 * plain `whereIn`.
 *
 * Local dates: an order belongs to the day it was placed (orders.created_at)
 * in its own branch's timezone. Company-level figures that are not tied to
 * one branch (customer months, campaign sends) use the company timezone.
 *
 * - wholeCompany: every brand of the company is in scope (company-wide rows
 *   such as company campaigns are included).
 * - wholeBrands: the branches are every branch of the brands in scope (not a
 *   hand-picked subset), so brand-level rows apply.
 */
final readonly class ReportFilter
{
    /**
     * @param  list<int>  $brandIds
     * @param  list<int>  $branchIds
     */
    public function __construct(
        public int $companyId,
        public array $brandIds,
        public array $branchIds,
        public string $from,
        public string $to,
        public ?OrderChannel $channel = null,
        public ?OrderType $type = null,
        public bool $wholeCompany = false,
        public bool $wholeBrands = true,
        public string $timezone = 'UTC',
        public string $currency = 'SAR',
    ) {}

    /** Every brand and branch of the company. */
    public static function forCompany(int $companyId, string $from, string $to): self
    {
        $brands = self::ids(DB::table('brands')->where('company_id', $companyId)->orderBy('id')->pluck('id')->all());

        return self::make($companyId, $brands, self::branchesOf($brands), $from, $to, wholeCompany: true, wholeBrands: true);
    }

    /**
     * These brands of the company and all their branches (company-wide rows,
     * such as company campaigns, stay out: only forCompany covers them).
     *
     * @param  list<int>  $brandIds
     */
    public static function forBrands(int $companyId, array $brandIds, string $from, string $to): self
    {
        $brands = self::ids(DB::table('brands')->where('company_id', $companyId)->whereIn('id', $brandIds)->orderBy('id')->pluck('id')->all());

        return self::make($companyId, $brands, self::branchesOf($brands), $from, $to, wholeCompany: false, wholeBrands: true);
    }

    /**
     * These branches of the company (and so their brands).
     *
     * @param  list<int>  $branchIds
     */
    public static function forBranches(int $companyId, array $branchIds, string $from, string $to): self
    {
        $branches = self::ids(DB::table('branches')->where('company_id', $companyId)->whereIn('id', $branchIds)->orderBy('id')->pluck('id')->all());
        $brands = self::ids(DB::table('branches')->whereIn('id', $branches)->distinct()->orderBy('brand_id')->pluck('brand_id')->all());
        $whole = $branches !== [] && count(self::branchesOf($brands)) === count($branches);

        return self::make($companyId, $brands, $branches, $from, $to, wholeCompany: false, wholeBrands: $whole);
    }

    public function withRange(string $from, string $to): self
    {
        [$from, $to] = self::range($from, $to, $this->timezone);

        return new self($this->companyId, $this->brandIds, $this->branchIds, $from, $to, $this->channel, $this->type,
            $this->wholeCompany, $this->wholeBrands, $this->timezone, $this->currency);
    }

    public function withChannelAndType(?OrderChannel $channel, ?OrderType $type): self
    {
        return new self($this->companyId, $this->brandIds, $this->branchIds, $this->from, $this->to, $channel, $type,
            $this->wholeCompany, $this->wholeBrands, $this->timezone, $this->currency);
    }

    /** The same number of days right before this range. */
    public function previous(): self
    {
        $days = $this->days();
        $start = $this->start($this->timezone);

        return $this->withRange($start->subDays($days)->toDateString(), $start->subDay()->toDateString());
    }

    /** Days in the range, both ends included. */
    public function days(): int
    {
        return (int) $this->start($this->timezone)->diffInDays($this->end($this->timezone)->subDay()) + 1;
    }

    /** Midnight at the start of `from`, in a timezone. */
    public function start(string $timezone): CarbonImmutable
    {
        return CarbonImmutable::createFromFormat('!Y-m-d', $this->from, $timezone) ?: CarbonImmutable::now($timezone)->startOfDay();
    }

    /** Midnight after `to` (exclusive end), in a timezone. */
    public function end(string $timezone): CarbonImmutable
    {
        $to = CarbonImmutable::createFromFormat('!Y-m-d', $this->to, $timezone) ?: CarbonImmutable::now($timezone)->startOfDay();

        return $to->addDay();
    }

    /** A stable signature, for caching and file names. */
    public function signature(): string
    {
        return implode('|', [
            $this->companyId, implode(',', $this->brandIds), implode(',', $this->branchIds), $this->from, $this->to,
            $this->channel->value ?? '*', $this->type->value ?? '*',
        ]);
    }

    /**
     * @param  list<int>  $brands
     * @param  list<int>  $branches
     */
    private static function make(int $companyId, array $brands, array $branches, string $from, string $to, bool $wholeCompany, bool $wholeBrands): self
    {
        $company = DB::table('companies')->where('id', $companyId)->first(['timezone', 'currency']);
        $timezone = is_object($company) && is_string($company->timezone) && $company->timezone !== '' ? $company->timezone : 'UTC';
        $currency = is_object($company) && is_string($company->currency) && $company->currency !== '' ? $company->currency : (string) config('platform.currency');
        [$from, $to] = self::range($from, $to, $timezone);

        return new self($companyId, $brands, $branches, $from, $to, null, null, $wholeCompany, $wholeBrands, $timezone, $currency);
    }

    /**
     * Valid Y-m-d dates in order; today for anything unreadable.
     *
     * @return array{0: string, 1: string}
     */
    private static function range(string $from, string $to, string $timezone): array
    {
        $today = CarbonImmutable::now($timezone)->toDateString();
        $valid = fn (string $date) => preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) === 1
            && CarbonImmutable::createFromFormat('!Y-m-d', $date, $timezone)?->toDateString() === $date;

        $from = $valid($from) ? $from : $today;
        $to = $valid($to) ? $to : $today;

        return $from > $to ? [$to, $from] : [$from, $to];
    }

    /**
     * @param  list<int>  $brands
     * @return list<int>
     */
    private static function branchesOf(array $brands): array
    {
        return $brands === [] ? [] : self::ids(DB::table('branches')->whereIn('brand_id', $brands)->orderBy('id')->pluck('id')->all());
    }

    /**
     * @param  array<mixed>  $ids
     * @return list<int>
     */
    private static function ids(array $ids): array
    {
        return array_values(array_unique(array_map(static fn (mixed $id): int => (int) $id, $ids)));
    }
}
