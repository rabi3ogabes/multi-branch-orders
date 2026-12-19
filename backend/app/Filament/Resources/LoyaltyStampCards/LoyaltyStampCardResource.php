<?php

namespace App\Filament\Resources\LoyaltyStampCards;

use App\Domain\Loyalty\Rewards\RewardKind;
use App\Domain\Loyalty\Stamps\StampCard;
use App\Domain\Marketing\Campaigns\MarketingAccess;
use App\Filament\Navigation\AdminNavigationGroup;
use App\Filament\Resources\LoyaltyRewards\LoyaltyRewardResource;
use App\Filament\Resources\LoyaltyStampCards\Pages\ManageLoyaltyStampCards;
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
use UnitEnum;

/**
 * Stamp cards: "order N times (from a brand, or any), get a treat". The
 * prize reuses the rewards wallet's kinds and becomes a personal code when
 * the card fills. HQ only.
 */
class LoyaltyStampCardResource extends Resource
{
    protected static string|UnitEnum|null $navigationGroup = AdminNavigationGroup::Loyalty;

    protected static ?string $model = StampCard::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedTicket;

    protected static ?int $navigationSort = 7;

    protected static ?string $recordTitleAttribute = 'name_en';

    public static function getNavigationLabel(): string
    {
        return __('loyalty.stamps.admin.nav');
    }

    public static function getModelLabel(): string
    {
        return __('loyalty.stamps.admin.model');
    }

    public static function getPluralModelLabel(): string
    {
        return __('loyalty.stamps.admin.nav');
    }

    public static function canViewAny(): bool
    {
        $user = LoyaltyRewardResource::user();

        return $user !== null && MarketingAccess::isHq($user);
    }

    /** A card customers have filled keeps its history: switch it off instead. */
    public static function canDelete(Model $record): bool
    {
        return self::canViewAny() && $record instanceof StampCard && ! $record->rewards()->exists();
    }

    /** @return Builder<StampCard> */
    public static function getEloquentQuery(): Builder
    {
        return StampCard::query()->where('company_id', LoyaltyRewardResource::user()->company_id ?? 0)
            ->withCount(['rewards']);
    }

    public static function form(Schema $schema): Schema
    {
        $kindIs = fn (RewardKind ...$kinds) => fn (Get $get): bool => in_array(RewardKind::tryFrom((string) $get('kind')), $kinds, true);
        $t = fn (string $key): string => __('loyalty.stamps.admin.'.$key);
        $user = LoyaltyRewardResource::user();

        return $schema->components([
            Section::make($t('section_card'))->columns(2)->schema([
                TextInput::make('name_en')->label($t('name_en'))->required()->maxLength(80),
                TextInput::make('name_ar')->label($t('name_ar'))->required()->maxLength(80),
                TextInput::make('description_en')->label($t('description_en'))->maxLength(200),
                TextInput::make('description_ar')->label($t('description_ar'))->maxLength(200),
                Select::make('brand_id')->label($t('brand'))->placeholder($t('every_brand'))
                    ->options(fn () => LoyaltyRewardResource::brandOptions($user)),
                TextInput::make('stamps_required')->label($t('stamps_required'))->integer()->required()
                    ->minValue(2)->maxValue(20)->default(5)->helperText($t('helper_stamps')),
                Money::input('min_subtotal')->label($t('min_subtotal'))->default(0)->required(),
                TextInput::make('sort')->label($t('sort'))->integer()->default(0)->minValue(0),
                Toggle::make('is_active')->label($t('active'))->default(true)->inline(false),
            ]),
            Section::make($t('section_prize'))->columns(2)->schema([
                Select::make('kind')->label($t('kind'))->required()->live()->default(RewardKind::FreeItem->value)
                    ->options(collect(RewardKind::cases())->mapWithKeys(fn (RewardKind $k) => [$k->value => $k->label()])->all()),
                Select::make('product_id')->label($t('product'))->searchable()->required()
                    ->options(fn () => LoyaltyRewardResource::productOptions($user))
                    ->visible($kindIs(RewardKind::FreeItem)),
                Money::input('amount')->label($t('amount'))->required()->visible($kindIs(RewardKind::Amount)),
                TextInput::make('percent')->label($t('percent'))->integer()->required()->minValue(1)->maxValue(100)->suffix('%')
                    ->visible($kindIs(RewardKind::Percent)),
                Money::input('max_discount')->label($t('max_discount'))->visible($kindIs(RewardKind::Percent, RewardKind::FreeDelivery)),
                TextInput::make('valid_days')->label($t('valid_days'))->integer()->required()->minValue(1)->maxValue(365)->default(30)
                    ->suffix($t('days'))->helperText($t('helper_valid')),
            ]),
        ]);
    }

    /**
     * Form fields to columns, as for rewards, except that a free-dish card
     * keeps its brand: the brand's orders are what fill it.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public static function toRecord(array $data): array
    {
        $brand = $data['brand_id'] ?? null;

        return [...LoyaltyRewardResource::toRecord($data), 'brand_id' => $brand];
    }

    public static function table(Table $table): Table
    {
        $t = fn (string $key): string => __('loyalty.stamps.admin.'.$key);

        return $table
            ->defaultSort('sort')
            ->columns([
                TextColumn::make('name')->label($t('section_card'))->weight('bold')
                    ->state(fn (StampCard $c) => $c->localized('name'))
                    ->description(fn (StampCard $c) => $c->stamps_required.' × · '.$c->kind->label()),
                TextColumn::make('brand.name_en')->label($t('brand'))->placeholder($t('every_brand')),
                TextColumn::make('collectors')->label($t('customers'))->numeric()
                    ->state(fn (StampCard $c) => $c->stamps()->distinct()->count('customer_id')),
                TextColumn::make('rewards_count')->label($t('filled'))->numeric(),
                ToggleColumn::make('is_active')->label($t('active')),
            ])
            ->recordActions([
                EditAction::make()->mutateRecordDataUsing(fn (array $data) => LoyaltyRewardResource::toForm($data))
                    ->mutateDataUsing(fn (array $data) => self::toRecord($data)),
                DeleteAction::make(),
            ])
            ->emptyStateHeading($t('empty'))
            ->emptyStateDescription($t('empty_body'));
    }

    public static function getPages(): array
    {
        return ['index' => ManageLoyaltyStampCards::route('/')];
    }
}
