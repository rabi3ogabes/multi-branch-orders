<?php

namespace App\Filament\Resources\LoyaltyRewards;

use App\Domain\Branches\Models\Brand;
use App\Domain\Loyalty\Rewards\LoyaltyReward;
use App\Domain\Loyalty\Rewards\RewardKind;
use App\Domain\Marketing\Campaigns\MarketingAccess;
use App\Domain\Menu\Models\Category;
use App\Domain\Menu\Models\Product;
use App\Filament\Navigation\AdminNavigationGroup;
use App\Filament\Resources\LoyaltyRewards\Pages\ManageLoyaltyRewards;
use App\Filament\Support\Money;
use App\Models\User;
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
 * The rewards wallet's catalogue: what customers swap their points for
 * (an amount or percent off, free delivery, a free dish), its price in
 * points, how long the code stays valid and optional limits. HQ only.
 */
class LoyaltyRewardResource extends Resource
{
    protected static string|UnitEnum|null $navigationGroup = AdminNavigationGroup::Loyalty;

    protected static ?string $model = LoyaltyReward::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedGift;

    protected static ?int $navigationSort = 6;

    protected static ?string $recordTitleAttribute = 'name_en';

    public static function getNavigationLabel(): string
    {
        return __('loyalty.rewards.admin.nav');
    }

    public static function getModelLabel(): string
    {
        return __('loyalty.rewards.admin.model');
    }

    public static function getPluralModelLabel(): string
    {
        return __('loyalty.rewards.admin.nav');
    }

    public static function user(): ?User
    {
        $user = auth()->user();

        return $user instanceof User ? $user : null;
    }

    public static function canViewAny(): bool
    {
        $user = self::user();

        return $user !== null && MarketingAccess::isHq($user);
    }

    public static function canDelete(Model $record): bool
    {
        return self::canViewAny() && $record instanceof LoyaltyReward && $record->claimed === 0;
    }

    /** @return Builder<LoyaltyReward> */
    public static function getEloquentQuery(): Builder
    {
        return LoyaltyReward::query()->where('company_id', self::user()->company_id ?? 0);
    }

    /** @return array<int, string> */
    private static function brands(): array
    {
        return self::brandOptions(self::user());
    }

    /** @return array<int, string> the company's dishes, "Brand · Dish" */
    private static function products(): array
    {
        return self::productOptions(self::user());
    }

    /** @return array<int, string> the user's company's brands (also used by stamp cards) */
    public static function brandOptions(?User $user): array
    {
        /** @var array<int, string> */
        return Brand::withoutGlobalScopes()->where('company_id', $user->company_id ?? 0)
            ->orderBy('sort')->pluck('name_en', 'id')->all();
    }

    /** @return array<int, string> the company's dishes, "Brand · Dish" (also used by stamp cards) */
    public static function productOptions(?User $user): array
    {
        $brands = self::brandOptions($user);
        $categories = Category::withoutGlobalScopes()->whereIn('brand_id', array_keys($brands) ?: [0])->pluck('brand_id', 'id');

        /** @var array<int, string> */
        return Product::withoutGlobalScopes()->whereIn('category_id', $categories->keys()->all() ?: [0])
            ->orderBy('name_en')->get(['id', 'name_en', 'category_id'])
            ->mapWithKeys(fn (Product $p) => [$p->id => ($brands[$categories[$p->category_id] ?? 0] ?? '').' · '.$p->name_en])
            ->all();
    }

    public static function form(Schema $schema): Schema
    {
        $kindIs = fn (RewardKind ...$kinds) => fn (Get $get): bool => in_array(RewardKind::tryFrom((string) $get('kind')), $kinds, true);
        $t = fn (string $key): string => __('loyalty.rewards.admin.'.$key);

        return $schema->components([
            Section::make($t('section_reward'))->columns(2)->schema([
                Select::make('kind')->label($t('kind'))->required()->live()->default(RewardKind::Amount->value)
                    ->options(collect(RewardKind::cases())->mapWithKeys(fn (RewardKind $k) => [$k->value => $k->label()])->all()),
                TextInput::make('points')->label($t('points'))->integer()->required()->minValue(1)->suffix('pts')
                    ->helperText($t('helper_points')),
                TextInput::make('name_en')->label($t('name_en'))->required()->maxLength(80),
                TextInput::make('name_ar')->label($t('name_ar'))->required()->maxLength(80),
                TextInput::make('description_en')->label($t('description_en'))->maxLength(200),
                TextInput::make('description_ar')->label($t('description_ar'))->maxLength(200),
                Money::input('amount')->label($t('amount'))->required()->visible($kindIs(RewardKind::Amount)),
                TextInput::make('percent')->label($t('percent'))->integer()->required()->minValue(1)->maxValue(100)->suffix('%')
                    ->visible($kindIs(RewardKind::Percent)),
                Money::input('max_discount')->label($t('max_discount'))->visible($kindIs(RewardKind::Percent, RewardKind::FreeDelivery)),
                Select::make('product_id')->label($t('product'))->searchable()->required()
                    ->options(fn () => self::products())
                    ->visible($kindIs(RewardKind::FreeItem)),
                Select::make('brand_id')->label($t('brand'))->placeholder($t('every_brand'))
                    ->options(fn () => self::brands())
                    ->hidden($kindIs(RewardKind::FreeItem)),
            ]),
            Section::make($t('section_limits'))->columns(3)->schema([
                Money::input('min_subtotal')->label($t('min_subtotal'))->default(0)->required(),
                TextInput::make('valid_days')->label($t('valid_days'))->integer()->required()->minValue(1)->maxValue(365)->default(30)
                    ->suffix($t('days'))->helperText($t('helper_valid')),
                TextInput::make('sort')->label($t('sort'))->integer()->default(0)->minValue(0),
                TextInput::make('stock')->label($t('stock'))->integer()->minValue(1)->placeholder($t('unlimited')),
                TextInput::make('per_customer')->label($t('per_customer'))->integer()->minValue(1)->placeholder($t('unlimited')),
                Toggle::make('is_active')->label($t('active'))->default(true)->inline(false),
            ]),
        ]);
    }

    /**
     * Form fields to columns: the amount or percent becomes `value`, a free
     * dish takes no brand (its own brand applies).
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public static function toRecord(array $data): array
    {
        $kind = RewardKind::from((string) $data['kind']);
        $data['value'] = match ($kind) {
            RewardKind::Amount => (int) ($data['amount'] ?? 0),
            RewardKind::Percent => (int) ($data['percent'] ?? 0),
            default => 0,
        };
        if ($kind === RewardKind::FreeItem) {
            $data['brand_id'] = null;
            $data['max_discount'] = null;
        } else {
            $data['product_id'] = null;
        }
        if ($kind === RewardKind::Amount) {
            $data['max_discount'] = null;
        }
        unset($data['amount'], $data['percent']);

        return $data;
    }

    /**
     * Columns to form fields (the reverse of toRecord).
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public static function toForm(array $data): array
    {
        $kind = RewardKind::tryFrom((string) ($data['kind'] ?? ''));
        $data['amount'] = $kind === RewardKind::Amount ? $data['value'] : null;
        $data['percent'] = $kind === RewardKind::Percent ? $data['value'] : null;

        return $data;
    }

    public static function table(Table $table): Table
    {
        $t = fn (string $key): string => __('loyalty.rewards.admin.'.$key);

        return $table
            ->defaultSort('sort')
            ->columns([
                TextColumn::make('name')->label($t('section_reward'))->weight('bold')
                    ->state(fn (LoyaltyReward $r) => $r->localized('name'))
                    ->description(fn (LoyaltyReward $r) => $r->kind->label()),
                TextColumn::make('points')->label($t('points'))->numeric()->sortable(),
                TextColumn::make('brand.name_en')->label($t('brand'))->placeholder($t('every_brand')),
                TextColumn::make('claimed')->label($t('claimed'))->numeric(),
                TextColumn::make('left')->label($t('left'))->state(fn (LoyaltyReward $r) => $r->left())->placeholder($t('unlimited')),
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
        return ['index' => ManageLoyaltyRewards::route('/')];
    }
}
