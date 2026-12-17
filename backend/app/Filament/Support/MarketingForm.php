<?php

namespace App\Filament\Support;

use App\Domain\Marketing\Campaigns\CampaignConfig;
use App\Domain\Marketing\Campaigns\CampaignTrigger;
use App\Domain\Marketing\Campaigns\CouponSpec;
use App\Domain\Marketing\Campaigns\DatabaseCampaignCatalog;
use App\Domain\Orders\Enums\CouponType;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Html;
use Filament\Schemas\Components\Tabs;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Components\Utilities\Get;
use Illuminate\Support\HtmlString;

/**
 * Form pieces shared by campaigns and broadcast variants: the reward (a
 * personal coupon), the EN/AR copy and its live preview with the
 * placeholders filled in.
 *
 * Reward form state: {type: none|percent|fixed|free_delivery|bogo, percent,
 * amount (minor units, typed as money), max_discount, min_subtotal,
 * valid_days}; stored as CouponSpec::toArray() or null.
 */
final class MarketingForm
{
    public const PLACEHOLDERS = ['name', 'brand', 'code', 'points', 'date'];

    /** @return list<Component> */
    public static function rewardFields(string $path): array
    {
        $type = fn (Get $get): string => (string) ($get($path.'.type') ?? 'none');

        return [
            Select::make($path.'.type')->label(__('marketing.admin.reward.type'))
                ->options(self::rewardTypes())
                ->default('none')->selectablePlaceholder(false)->live(),
            TextInput::make($path.'.percent')->label(__('marketing.admin.reward.percent'))
                ->numeric()->integer()->minValue(1)->maxValue(100)->suffix('%')
                ->required(fn (Get $get) => $type($get) === CouponType::Percent->value)
                ->visible(fn (Get $get) => $type($get) === CouponType::Percent->value),
            Money::input($path.'.amount')->label(__('marketing.admin.reward.amount'))
                ->required(fn (Get $get) => $type($get) === CouponType::Fixed->value)
                ->visible(fn (Get $get) => $type($get) === CouponType::Fixed->value),
            Money::input($path.'.max_discount')->label(__('marketing.admin.reward.max_discount'))
                ->helperText(__('marketing.admin.reward.max_discount_help'))
                ->visible(fn (Get $get) => $type($get) !== 'none' && $type($get) !== CouponType::Fixed->value),
            Money::input($path.'.min_subtotal')->label(__('marketing.admin.reward.min_subtotal'))
                ->visible(fn (Get $get) => $type($get) !== 'none'),
            TextInput::make($path.'.valid_days')->label(__('marketing.admin.reward.valid_days'))
                ->numeric()->integer()->minValue(1)->maxValue(365)->default(7)->suffix(__('marketing.admin.days'))
                ->visible(fn (Get $get) => $type($get) !== 'none'),
        ];
    }

    /** @return array<string, string> */
    public static function rewardTypes(): array
    {
        $types = ['none' => __('marketing.admin.reward.types.none')];
        foreach (CouponType::cases() as $case) {
            $types[$case->value] = __('marketing.admin.reward.types.'.$case->value);
        }

        return $types;
    }

    /**
     * Stored reward → form state.
     *
     * @param  array<string, mixed>|null  $reward
     * @return array<string, mixed>
     */
    public static function rewardToForm(?array $reward): array
    {
        $spec = DatabaseCampaignCatalog::reward($reward);
        if ($spec === null) {
            return ['type' => 'none', 'valid_days' => 7];
        }

        return [
            'type' => $spec->type,
            'percent' => $spec->type === CouponType::Percent->value ? $spec->value : null,
            'amount' => $spec->type === CouponType::Fixed->value ? $spec->value : null,
            'max_discount' => $spec->maxDiscount,
            'min_subtotal' => $spec->minSubtotal ?: null,
            'valid_days' => $spec->validDays,
        ];
    }

    /**
     * Form state → stored reward (null for none).
     *
     * @param  array<string, mixed>|null  $state
     * @return array{type: string, value: int, max_discount: int|null, min_subtotal: int, valid_days: int}|null
     */
    public static function rewardFromForm(?array $state): ?array
    {
        $type = CouponType::tryFrom((string) ($state['type'] ?? ''));
        if ($type === null) {
            return null;
        }

        $value = match ($type) {
            CouponType::Percent => (int) ($state['percent'] ?? 0),
            CouponType::Fixed => (int) ($state['amount'] ?? 0),
            default => 0,
        };
        $max = $type === CouponType::Fixed ? null : ($state['max_discount'] ?? null);

        return (new CouponSpec(
            type: $type->value,
            value: $value,
            maxDiscount: is_numeric($max) && (int) $max > 0 ? (int) $max : null,
            minSubtotal: max(0, (int) ($state['min_subtotal'] ?? 0)),
            validDays: max(1, (int) ($state['valid_days'] ?? 7)),
        ))->toArray();
    }

    /**
     * A one-line summary of a stored reward for tables.
     *
     * @param  array<string, mixed>|null  $reward
     */
    public static function rewardSummary(?array $reward): string
    {
        $spec = DatabaseCampaignCatalog::reward($reward);

        return match (true) {
            $spec === null => __('marketing.admin.reward.types.none'),
            $spec->type === CouponType::Percent->value => __('marketing.admin.reward.summary.percent', ['value' => $spec->value, 'days' => $spec->validDays]),
            $spec->type === CouponType::Fixed->value => __('marketing.admin.reward.summary.fixed', ['value' => Money::format($spec->value), 'days' => $spec->validDays]),
            default => __('marketing.admin.reward.summary.other', ['type' => __('marketing.admin.reward.types.'.$spec->type), 'days' => $spec->validDays]),
        };
    }

    /**
     * EN/AR title and body tabs, with a live preview under each.
     *
     * @param  bool  $required  broadcasts must write their own words; campaigns fall back to the defaults
     * @param  (callable(string, string, Get): string)|null  $placeholder  the default text (locale, title|body) shown when a field is left empty
     */
    public static function copyTabs(string $path, bool $required, ?callable $placeholder = null): Tabs
    {
        $tabs = [];
        foreach (['en' => 'English', 'ar' => 'العربية'] as $locale => $label) {
            $rtl = $locale === 'ar' ? ['dir' => 'rtl'] : [];
            $tabs[] = Tab::make($label)->schema([
                TextInput::make($path.'.'.$locale.'.title')->label(__('marketing.admin.copy.title'))
                    ->maxLength(80)->required($required)->live(onBlur: true)->extraInputAttributes($rtl)
                    ->placeholder($placeholder !== null ? fn (Get $get) => $placeholder($locale, 'title', $get) : null),
                Textarea::make($path.'.'.$locale.'.body')->label(__('marketing.admin.copy.body'))
                    ->rows(3)->maxLength(240)->required($required)->live(onBlur: true)->extraInputAttributes($rtl)
                    ->placeholder($placeholder !== null ? fn (Get $get) => $placeholder($locale, 'body', $get) : null),
                Html::make(fn (Get $get) => self::preview(
                    (string) ($get($path.'.'.$locale.'.title') ?: ($placeholder !== null ? $placeholder($locale, 'title', $get) : '')),
                    (string) ($get($path.'.'.$locale.'.body') ?: ($placeholder !== null ? $placeholder($locale, 'body', $get) : '')),
                    $locale,
                )),
            ]);
        }

        return Tabs::make(__('marketing.admin.copy.heading'))->tabs($tabs)->columnSpanFull();
    }

    /**
     * Example values for the placeholders, per language.
     *
     * @return array<string, string>
     */
    public static function sampleVars(string $locale): array
    {
        return $locale === 'ar'
            ? ['name' => 'سارة', 'brand' => 'برجر هاوس', 'code' => 'GIFT-7Q4MZ', 'points' => '200', 'date' => '2026-12-31']
            : ['name' => 'Sara', 'brand' => 'Burger House', 'code' => 'GIFT-7Q4MZ', 'points' => '200', 'date' => '2026-12-31'];
    }

    /** A phone-style notification card with the placeholders filled in. */
    public static function preview(string $title, string $body, string $locale): HtmlString
    {
        $config = new CampaignConfig(0, CampaignTrigger::Broadcast, 0, null, true, 0, [], null, [$locale => ['title' => $title, 'body' => $body]]);
        $text = $config->text($locale, self::sampleVars($locale));
        $dir = $locale === 'ar' ? 'rtl' : 'ltr';
        $hint = e(__('marketing.admin.copy.placeholders', ['list' => '{'.implode('} {', self::PLACEHOLDERS).'}']));

        return new HtmlString(
            '<div style="display:grid;gap:.5rem">'
            .'<div dir="'.$dir.'" style="max-width:24rem;border-radius:1.1rem;padding:.8rem 1rem;background:rgb(250 250 249);border:1px solid rgb(0 0 0 / .08);box-shadow:0 8px 24px -12px rgb(0 0 0 / .25)">'
            .'<div style="font-size:.7rem;letter-spacing:.04em;text-transform:uppercase;color:rgb(120 113 108)">'.e(__('marketing.admin.copy.preview')).'</div>'
            .'<div style="font-weight:700;font-size:.95rem;margin-top:.25rem;color:rgb(28 25 23)">'.e($text['title'] !== '' ? $text['title'] : '—').'</div>'
            .'<div style="font-size:.875rem;line-height:1.4;margin-top:.15rem;color:rgb(68 64 60)">'.nl2br(e($text['body'] !== '' ? $text['body'] : '—')).'</div>'
            .'</div>'
            .'<div style="font-size:.75rem;color:rgb(120 113 108)">'.$hint.'</div>'
            .'</div>'
        );
    }

    /**
     * Stored copy → form state (blank strings for missing fields).
     *
     * @param  array<string, mixed>|null  $copy
     * @return array<string, array{title: string, body: string}>
     */
    public static function copyToForm(?array $copy): array
    {
        $state = [];
        foreach (DatabaseCampaignCatalog::LOCALES as $locale) {
            $own = is_array($copy[$locale] ?? null) ? $copy[$locale] : [];
            $state[$locale] = ['title' => (string) ($own['title'] ?? ''), 'body' => (string) ($own['body'] ?? '')];
        }

        return $state;
    }

    /**
     * Form state → stored copy: trimmed, empty fields left out (null if nothing).
     *
     * @param  array<string, mixed>|null  $state
     * @return array<string, array<string, string>>|null
     */
    public static function copyFromForm(?array $state): ?array
    {
        $copy = [];
        foreach (DatabaseCampaignCatalog::LOCALES as $locale) {
            $own = is_array($state[$locale] ?? null) ? $state[$locale] : [];
            foreach (['title', 'body'] as $field) {
                $value = trim((string) ($own[$field] ?? ''));
                if ($value !== '') {
                    $copy[$locale][$field] = $value;
                }
            }
        }

        return $copy === [] ? null : $copy;
    }
}
