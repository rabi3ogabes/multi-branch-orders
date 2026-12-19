<?php

namespace App\Filament\Resources\Coupons;

use App\Domain\Branches\Models\Branch;
use App\Domain\Branches\Models\Brand;
use App\Domain\Marketing\Campaigns\MarketingAccess;
use App\Domain\Marketing\Models\Coupon;
use App\Domain\Menu\Models\Category;
use App\Domain\Menu\Models\Product;
use App\Domain\Orders\Enums\CouponType;
use App\Filament\Navigation\AdminNavigationGroup;
use App\Filament\Resources\Coupons\Pages\CreateCoupon;
use App\Filament\Resources\Coupons\Pages\EditCoupon;
use App\Filament\Resources\Coupons\Pages\ListCoupons;
use App\Filament\Support\Money;
use App\Models\User;
use BackedEnum;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ToggleColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\Rule;
use UnitEnum;

/**
 * Discount codes: percent, fixed amount, free delivery and BOGO, limited to
 * a brand, a branch and/or some products or categories, with usage limits,
 * dates and first-order-only. HQ admins manage every code of their company;
 * brand managers manage their brands' codes (a brand is required for them).
 * Personal vouchers that campaigns issue are listed (filter) but read-only.
 */
class CouponResource extends Resource
{
    protected static string|UnitEnum|null $navigationGroup = AdminNavigationGroup::Marketing;

    protected static ?string $model = Coupon::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedTicket;

    protected static ?int $navigationSort = 4;

    protected static ?string $recordTitleAttribute = 'code';

    public static function getNavigationLabel(): string
    {
        return __('admin_coupons.nav');
    }

    public static function getModelLabel(): string
    {
        return __('admin_coupons.model');
    }

    public static function getPluralModelLabel(): string
    {
        return __('admin_coupons.models');
    }

    public static function user(): ?User
    {
        $user = auth()->user();

        return $user instanceof User ? $user : null;
    }

    public static function canViewAny(): bool
    {
        return MarketingAccess::canUse(self::user());
    }

    public static function canCreate(): bool
    {
        return self::canViewAny();
    }

    public static function canView(Model $record): bool
    {
        $user = self::user();

        return $user !== null && $record instanceof Coupon
            && MarketingAccess::canSee($user, $record->company_id, $record->brand_id, companyRowsVisible: false);
    }

    public static function canEdit(Model $record): bool
    {
        $user = self::user();

        return $user !== null && $record instanceof Coupon && $record->customer_id === null
            && MarketingAccess::canManage($user, $record->company_id, $record->brand_id);
    }

    public static function canDelete(Model $record): bool
    {
        return self::canEdit($record) && $record instanceof Coupon && $record->uses === 0;
    }

    /** @return Builder<Coupon> */
    public static function getEloquentQuery(): Builder
    {
        $query = Coupon::query();
        $user = self::user();
        if (! MarketingAccess::canUse($user)) {
            return $query->whereRaw('1 = 0');
        }

        /** @var User $user */
        $query->where('coupons.company_id', $user->company_id);
        $brands = MarketingAccess::brandIds($user);

        return $brands === null ? $query : $query->whereIn('coupons.brand_id', $brands === [] ? [0] : $brands);
    }

    /** @return array<int, string> */
    public static function brandOptions(): array
    {
        $user = self::user();
        if ($user === null || $user->company_id === null) {
            return [];
        }
        $brands = MarketingAccess::brandIds($user);

        /** @var array<int, string> */
        return Brand::withoutGlobalScopes()->where('company_id', $user->company_id)
            ->when($brands !== null, fn (Builder $q) => $q->whereIn('id', $brands ?: [0]))
            ->orderBy('sort')->orderBy('name_en')->pluck('name_en', 'id')->all();
    }

    public static function form(Schema $schema): Schema
    {
        $typeIs = fn (CouponType ...$types) => fn (Get $get): bool => in_array(self::typeOf($get), $types, true);
        $isHq = fn (): bool => ($user = self::user()) !== null && MarketingAccess::isHq($user);

        return $schema->components([
            Section::make(__('admin_coupons.sections.code'))->columns(2)->schema([
                TextInput::make('code')->label(__('admin_coupons.fields.code'))->required()->maxLength(32)
                    ->default(fn () => Coupon::newCode('PROMO'))
                    ->dehydrateStateUsing(fn (?string $state) => strtoupper(trim((string) $state)))
                    ->rule('alpha_dash')
                    ->unique(ignoreRecord: true)
                    ->helperText(__('admin_coupons.fields.code_help')),
                Select::make('type')->label(__('admin_common.type'))->required()->live()->default(CouponType::Percent->value)
                    ->options(self::typeOptions())
                    ->helperText(__('admin_coupons.fields.type_help')),
                TextInput::make('value')->label(__('admin_coupons.fields.percent'))->integer()->required()->minValue(1)->maxValue(100)->suffix('%')
                    ->visible($typeIs(CouponType::Percent)),
                Money::input('amount')->label(__('admin_coupons.fields.amount'))->required()
                    ->visible($typeIs(CouponType::Fixed))
                    ->afterStateHydrated(function (TextInput $component, ?Coupon $record): void {
                        if ($record?->type === CouponType::Fixed) {
                            $component->state(number_format($record->value / 100, 2, '.', ''));
                        }
                    }),
                Money::input('max_discount')->label(__('admin_coupons.fields.max_discount'))
                    ->helperText(__('admin_coupons.fields.max_discount_help')),
                Money::input('min_subtotal')->label(__('admin_coupons.fields.min_subtotal'))->default(0)->required(),
                Toggle::make('is_active')->label(__('admin_common.active'))->default(true)->inline(false),
            ]),

            Section::make(__('admin_coupons.sections.store'))->columns(2)->schema([
                Toggle::make('is_featured')->label(__('admin_coupons.fields.featured'))->live()->inline(false)
                    ->helperText(__('admin_coupons.fields.featured_help')),
                TextInput::make('headline_en')->label(__('admin_coupons.fields.headline_en'))->maxLength(80)
                    ->required(fn (Get $get): bool => (bool) $get('is_featured')),
                TextInput::make('headline_ar')->label(__('admin_coupons.fields.headline_ar'))->maxLength(80)
                    ->required(fn (Get $get): bool => (bool) $get('is_featured')),
            ]),

            Section::make(__('admin_coupons.sections.where'))->columns(2)->schema([
                Select::make('brand_id')->label(__('admin_common.brand'))
                    ->options(fn () => self::brandOptions())
                    ->required(fn () => ! $isHq())
                    ->placeholder(__('admin_common.every_brand'))
                    ->live()
                    ->afterStateUpdated(function (Set $set): void {
                        $set('branch_id', null);
                        $set('product_ids', []);
                        $set('category_ids', []);
                    }),
                Select::make('branch_id')->label(__('admin_common.branch'))
                    ->options(fn (Get $get) => $get('brand_id') ? Branch::withoutGlobalScopes()->where('brand_id', (int) $get('brand_id'))->orderBy('name_en')->pluck('name_en', 'id')->all() : [])
                    ->disabled(fn (Get $get) => ! $get('brand_id'))
                    ->placeholder(__('admin_common.every_branch'))
                    ->rule(fn (Get $get) => Rule::exists('branches', 'id')->where('brand_id', (int) $get('brand_id'))),
                Select::make('category_ids')->label(__('admin_coupons.fields.categories'))->multiple()
                    ->options(fn (Get $get) => $get('brand_id') ? Category::withoutGlobalScopes()->where('brand_id', (int) $get('brand_id'))->orderBy('name_en')->pluck('name_en', 'id')->all() : [])
                    ->disabled(fn (Get $get) => ! $get('brand_id'))
                    ->dehydrateStateUsing(fn (mixed $state) => self::ids($state)),
                Select::make('product_ids')->label(__('admin_coupons.fields.products'))->multiple()->searchable()
                    ->options(fn (Get $get) => $get('brand_id') ? Product::withoutGlobalScopes()->whereIn('category_id', Category::withoutGlobalScopes()->select('id')->where('brand_id', (int) $get('brand_id')))->orderBy('name_en')->pluck('name_en', 'id')->all() : [])
                    ->disabled(fn (Get $get) => ! $get('brand_id'))
                    ->dehydrateStateUsing(fn (mixed $state) => self::ids($state))
                    ->helperText(__('admin_coupons.fields.products_help')),
            ]),

            Section::make(__('admin_coupons.sections.limits'))->columns(3)->schema([
                TextInput::make('max_uses')->label(__('admin_coupons.fields.max_uses'))->integer()->minValue(1)->placeholder(__('admin_coupons.fields.unlimited')),
                TextInput::make('max_uses_per_customer')->label(__('admin_coupons.fields.per_customer'))->integer()->required()->minValue(1)->default(1),
                Toggle::make('first_order_only')->label(__('admin_coupons.fields.first_order'))->inline(false)
                    ->helperText(__('admin_coupons.fields.first_order_help')),
                DateTimePicker::make('starts_at')->label(__('admin_coupons.fields.starts'))->seconds(false),
                DateTimePicker::make('expires_at')->label(__('admin_coupons.fields.ends'))->seconds(false)->after('starts_at'),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('code')->label(__('admin_coupons.fields.code'))->searchable()->copyable()->weight('semibold')
                    ->description(fn (Coupon $record) => $record->customer_id === null ? null : __('admin_coupons.columns.personal', ['reason' => $record->reason])),
                TextColumn::make('type')->label(__('admin_common.type'))->badge()->formatStateUsing(fn (CouponType $state) => $state->label()),
                TextColumn::make('value')->label(__('admin_coupons.columns.gives'))->state(fn (Coupon $record) => self::describe($record)),
                TextColumn::make('brand.name_en')->label(__('admin_common.brand'))->placeholder(__('admin_common.every_brand'))->badge()->color('gray'),
                TextColumn::make('branch.name_en')->label(__('admin_common.branch'))->placeholder('—')->toggleable(),
                TextColumn::make('uses')->label(__('admin_coupons.columns.used'))->state(fn (Coupon $record) => $record->uses.($record->max_uses === null ? '' : ' / '.$record->max_uses)),
                TextColumn::make('expires_at')->label(__('admin_coupons.fields.ends'))->dateTime('d M Y, H:i')->placeholder(__('admin_common.never'))->sortable(),
                ToggleColumn::make('is_active')->label(__('admin_common.active'))
                    ->disabled(fn (Coupon $record) => ! self::canEdit($record)),
            ])
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['brand', 'branch']))
            ->filters([
                TernaryFilter::make('personal')->label(__('admin_coupons.filters.personal'))
                    ->placeholder(__('admin_coupons.filters.public'))
                    ->trueLabel(__('admin_coupons.filters.personal'))
                    ->falseLabel(__('admin_coupons.filters.everything'))
                    ->default(null)
                    ->queries(
                        true: fn (Builder $q) => $q->whereNotNull('customer_id'),
                        false: fn (Builder $q) => $q,
                        blank: fn (Builder $q) => $q->whereNull('customer_id'),
                    ),
                SelectFilter::make('type')->label(__('admin_common.type'))->options(self::typeOptions()),
                SelectFilter::make('brand_id')->label(__('admin_common.brand'))->options(fn () => self::brandOptions()),
            ])
            ->recordActions([EditAction::make()]);
    }

    public static function describe(Coupon $coupon): string
    {
        return match ($coupon->type) {
            CouponType::Percent => $coupon->value.'%',
            CouponType::Fixed => Money::format($coupon->value),
            CouponType::FreeDelivery => __('admin_coupons.gives.free_delivery'),
            CouponType::Bogo => __('admin_coupons.gives.bogo'),
        };
    }

    /** @return array<string, string> */
    public static function typeOptions(): array
    {
        return collect(CouponType::cases())->mapWithKeys(fn (CouponType $t) => [$t->value => $t->label()])->all();
    }

    public static function getPages(): array
    {
        return [
            'index' => ListCoupons::route('/'),
            'create' => CreateCoupon::route('/create'),
            'edit' => EditCoupon::route('/{record}/edit'),
        ];
    }

    private static function typeOf(Get $get): ?CouponType
    {
        $state = $get('type');

        return $state instanceof CouponType ? $state : CouponType::tryFrom((string) $state);
    }

    /** @return list<int>|null */
    private static function ids(mixed $state): ?array
    {
        $ids = array_values(array_unique(array_map('intval', array_filter((array) $state, 'is_numeric'))));

        return $ids === [] ? null : $ids;
    }
}
