<?php

namespace App\Filament\Resources\LoyaltyBadges;

use App\Domain\Loyalty\Badges\Badge;
use App\Domain\Loyalty\Badges\BadgeRule;
use App\Domain\Marketing\Campaigns\MarketingAccess;
use App\Filament\Navigation\AdminNavigationGroup;
use App\Filament\Resources\LoyaltyBadges\Pages\ManageLoyaltyBadges;
use App\Filament\Resources\LoyaltyRewards\LoyaltyRewardResource;
use App\Filament\Support\Money;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ToggleColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;
use UnitEnum;

/**
 * Badges: milestones customers unlock by ordering, with an icon, a rule,
 * a threshold and optional bonus points. HQ only.
 */
class LoyaltyBadgeResource extends Resource
{
    protected static string|UnitEnum|null $navigationGroup = AdminNavigationGroup::Loyalty;

    protected static ?string $model = Badge::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedTrophy;

    protected static ?int $navigationSort = 8;

    protected static ?string $recordTitleAttribute = 'name_en';

    public static function getNavigationLabel(): string
    {
        return __('loyalty.badges.admin.nav');
    }

    public static function getModelLabel(): string
    {
        return __('loyalty.badges.admin.model');
    }

    public static function getPluralModelLabel(): string
    {
        return __('loyalty.badges.admin.nav');
    }

    public static function canViewAny(): bool
    {
        $user = LoyaltyRewardResource::user();

        return $user !== null && MarketingAccess::isHq($user);
    }

    /** A badge someone has earned keeps its history: switch it off instead. */
    public static function canDelete(Model $record): bool
    {
        return self::canViewAny() && $record instanceof Badge && ! $record->earners()->exists();
    }

    /** @return Builder<Badge> */
    public static function getEloquentQuery(): Builder
    {
        return Badge::query()->where('company_id', LoyaltyRewardResource::user()->company_id ?? 0)->withCount('earners');
    }

    public static function form(Schema $schema): Schema
    {
        $t = fn (string $key): string => __('loyalty.badges.admin.'.$key);
        $rule = fn (Get $get): ?BadgeRule => BadgeRule::tryFrom((string) $get('rule'));
        $user = LoyaltyRewardResource::user();

        return $schema->components([
            Section::make($t('section_badge'))->columns(2)->schema([
                TextInput::make('name_en')->label($t('name_en'))->required()->maxLength(60),
                TextInput::make('name_ar')->label($t('name_ar'))->required()->maxLength(60),
                TextInput::make('description_en')->label($t('description_en'))->maxLength(160),
                TextInput::make('description_ar')->label($t('description_ar'))->maxLength(160),
                Select::make('icon')->label($t('icon'))->required()->default('emoji_events')
                    ->options(collect(Badge::ICONS)->mapWithKeys(fn (string $i) => [$i => Str::headline($i)])->all()),
                TextInput::make('sort')->label($t('sort'))->integer()->default(0)->minValue(0),
                Toggle::make('is_active')->label($t('active'))->default(true)->inline(false),
            ]),
            Section::make($t('section_rule'))->columns(2)->schema([
                Select::make('rule')->label($t('rule'))->required()->live()->default(BadgeRule::Orders->value)
                    ->options(collect(BadgeRule::cases())->mapWithKeys(fn (BadgeRule $r) => [$r->value => $r->label()])->all()),
                TextInput::make('threshold')->label($t('threshold'))->integer()->required()->minValue(1)->maxValue(10000)
                    ->helperText($t('helper_threshold'))
                    ->hidden(fn (Get $get) => $rule($get)?->isMoney() === true),
                Money::input('threshold_money')->label($t('threshold_money'))->required()
                    ->visible(fn (Get $get) => $rule($get)?->isMoney() === true),
                Select::make('brand_id')->label($t('brand'))->placeholder($t('every_brand'))
                    ->options(fn () => LoyaltyRewardResource::brandOptions($user))
                    ->visible(fn (Get $get) => $rule($get)?->takesBrand() === true),
                TextInput::make('bonus_points')->label($t('bonus_points'))->integer()->minValue(0)->maxValue(100000)->default(0)
                    ->suffix('pts')->helperText($t('helper_bonus')),
            ]),
        ]);
    }

    /**
     * Form fields to columns: a money threshold is typed as QAR; a rule
     * without brands takes none.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public static function toRecord(array $data): array
    {
        $rule = BadgeRule::from((string) $data['rule']);
        if ($rule->isMoney()) {
            $data['threshold'] = (int) ($data['threshold_money'] ?? 0);
        }
        if (! $rule->takesBrand()) {
            $data['brand_id'] = null;
        }
        unset($data['threshold_money']);

        return $data;
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public static function toForm(array $data): array
    {
        $rule = BadgeRule::tryFrom((string) ($data['rule'] ?? ''));
        $data['threshold_money'] = $rule?->isMoney() === true ? $data['threshold'] : null;

        return $data;
    }

    public static function table(Table $table): Table
    {
        $t = fn (string $key): string => __('loyalty.badges.admin.'.$key);

        return $table
            ->defaultSort('sort')
            ->columns([
                TextColumn::make('name')->label($t('section_badge'))->weight('bold')
                    ->state(fn (Badge $b) => $b->localized('name'))
                    ->description(fn (Badge $b) => $b->rule->label().' · '.($b->rule->isMoney()
                        ? number_format($b->threshold / 100, 2).' '.config('platform.currency')
                        : $b->threshold)),
                TextColumn::make('brand.name_en')->label($t('brand'))->placeholder($t('every_brand')),
                TextColumn::make('bonus_points')->label($t('bonus_points'))->numeric(),
                TextColumn::make('earners_count')->label($t('earned'))->numeric(),
                ToggleColumn::make('is_active')->label($t('active')),
            ])
            ->recordActions([
                EditAction::make()->mutateRecordDataUsing(fn (array $data) => self::toForm($data))
                    ->mutateDataUsing(fn (array $data) => self::toRecord($data)),
                DeleteAction::make(),
            ])
            ->emptyStateHeading($t('empty'))
            ->emptyStateDescription($t('empty_body'));
    }

    public static function getPages(): array
    {
        return ['index' => ManageLoyaltyBadges::route('/')];
    }
}
