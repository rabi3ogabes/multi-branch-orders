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
            Section::make('Code')->columns(2)->schema([
                TextInput::make('code')->required()->maxLength(32)
                    ->default(fn () => Coupon::newCode('PROMO'))
                    ->dehydrateStateUsing(fn (?string $state) => strtoupper(trim((string) $state)))
                    ->rule('alpha_dash')
                    ->unique(ignoreRecord: true)
                    ->helperText('What customers type at checkout. Letters, digits and dashes.'),
                Select::make('type')->required()->live()->default(CouponType::Percent->value)
                    ->options(collect(CouponType::cases())->mapWithKeys(fn (CouponType $t) => [$t->value => $t->label('en')])->all())
                    ->helperText('Buy one, get one free: with two or more qualifying items, the cheapest one is free (once per order).'),
                TextInput::make('value')->label('Percent off')->integer()->required()->minValue(1)->maxValue(100)->suffix('%')
                    ->visible($typeIs(CouponType::Percent)),
                Money::input('amount')->label('Amount off')->required()
                    ->visible($typeIs(CouponType::Fixed))
                    ->afterStateHydrated(function (TextInput $component, ?Coupon $record): void {
                        if ($record?->type === CouponType::Fixed) {
                            $component->state(number_format($record->value / 100, 2, '.', ''));
                        }
                    }),
                Money::input('max_discount')->label('Discount at most')
                    ->helperText('Optional cap. For free delivery: the most of the fee it pays.'),
                Money::input('min_subtotal')->label('Minimum order')->default(0)->required(),
                Toggle::make('is_active')->label('Active')->default(true)->inline(false),
            ]),

            Section::make('On the store')->columns(2)->schema([
                Toggle::make('is_featured')->label('Show on the store as an offer')->live()->inline(false)
                    ->helperText('Customers see it on the home page and in the apps, with its code.'),
                TextInput::make('headline_en')->label('Headline (English)')->maxLength(80)
                    ->required(fn (Get $get): bool => (bool) $get('is_featured')),
                TextInput::make('headline_ar')->label('Headline (Arabic)')->maxLength(80)
                    ->required(fn (Get $get): bool => (bool) $get('is_featured')),
            ]),

            Section::make('Where it works')->columns(2)->schema([
                Select::make('brand_id')->label('Brand')
                    ->options(fn () => self::brandOptions())
                    ->required(fn () => ! $isHq())
                    ->placeholder('Every brand')
                    ->live()
                    ->afterStateUpdated(function (Set $set): void {
                        $set('branch_id', null);
                        $set('product_ids', []);
                        $set('category_ids', []);
                    }),
                Select::make('branch_id')->label('Branch')
                    ->options(fn (Get $get) => $get('brand_id') ? Branch::withoutGlobalScopes()->where('brand_id', (int) $get('brand_id'))->orderBy('name_en')->pluck('name_en', 'id')->all() : [])
                    ->disabled(fn (Get $get) => ! $get('brand_id'))
                    ->placeholder('Every branch')
                    ->rule(fn (Get $get) => Rule::exists('branches', 'id')->where('brand_id', (int) $get('brand_id'))),
                Select::make('category_ids')->label('Only these categories')->multiple()
                    ->options(fn (Get $get) => $get('brand_id') ? Category::withoutGlobalScopes()->where('brand_id', (int) $get('brand_id'))->orderBy('name_en')->pluck('name_en', 'id')->all() : [])
                    ->disabled(fn (Get $get) => ! $get('brand_id'))
                    ->dehydrateStateUsing(fn (mixed $state) => self::ids($state)),
                Select::make('product_ids')->label('Only these products')->multiple()->searchable()
                    ->options(fn (Get $get) => $get('brand_id') ? Product::withoutGlobalScopes()->whereIn('category_id', Category::withoutGlobalScopes()->select('id')->where('brand_id', (int) $get('brand_id')))->orderBy('name_en')->pluck('name_en', 'id')->all() : [])
                    ->disabled(fn (Get $get) => ! $get('brand_id'))
                    ->dehydrateStateUsing(fn (mixed $state) => self::ids($state))
                    ->helperText('Leave both empty for the whole menu.'),
            ]),

            Section::make('Limits')->columns(3)->schema([
                TextInput::make('max_uses')->label('Uses in total')->integer()->minValue(1)->placeholder('Unlimited'),
                TextInput::make('max_uses_per_customer')->label('Uses per customer')->integer()->required()->minValue(1)->default(1),
                Toggle::make('first_order_only')->label('First order only')->inline(false)
                    ->helperText('Only for customers who never ordered before.'),
                DateTimePicker::make('starts_at')->label('Starts')->seconds(false),
                DateTimePicker::make('expires_at')->label('Ends')->seconds(false)->after('starts_at'),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('code')->searchable()->copyable()->weight('semibold')
                    ->description(fn (Coupon $record) => $record->customer_id === null ? null : 'Personal · '.$record->reason),
                TextColumn::make('type')->badge()->formatStateUsing(fn (CouponType $state) => $state->label('en')),
                TextColumn::make('value')->label('Gives')->state(fn (Coupon $record) => self::describe($record)),
                TextColumn::make('brand.name_en')->label('Brand')->placeholder('Every brand')->badge()->color('gray'),
                TextColumn::make('branch.name_en')->label('Branch')->placeholder('—')->toggleable(),
                TextColumn::make('uses')->label('Used')->state(fn (Coupon $record) => $record->uses.($record->max_uses === null ? '' : ' / '.$record->max_uses)),
                TextColumn::make('expires_at')->label('Ends')->dateTime('d M Y, H:i')->placeholder('Never')->sortable(),
                ToggleColumn::make('is_active')->label('Active')
                    ->disabled(fn (Coupon $record) => ! self::canEdit($record)),
            ])
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['brand', 'branch']))
            ->filters([
                TernaryFilter::make('personal')->label('Personal vouchers')
                    ->placeholder('Public codes')
                    ->trueLabel('Personal vouchers')
                    ->falseLabel('Everything')
                    ->default(null)
                    ->queries(
                        true: fn (Builder $q) => $q->whereNotNull('customer_id'),
                        false: fn (Builder $q) => $q,
                        blank: fn (Builder $q) => $q->whereNull('customer_id'),
                    ),
                SelectFilter::make('type')->options(collect(CouponType::cases())->mapWithKeys(fn (CouponType $t) => [$t->value => $t->label('en')])->all()),
                SelectFilter::make('brand_id')->label('Brand')->options(fn () => self::brandOptions()),
            ])
            ->recordActions([EditAction::make()]);
    }

    public static function describe(Coupon $coupon): string
    {
        return match ($coupon->type) {
            CouponType::Percent => $coupon->value.'%',
            CouponType::Fixed => Money::format($coupon->value),
            CouponType::FreeDelivery => 'Free delivery',
            CouponType::Bogo => '1 + 1 free',
        };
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
