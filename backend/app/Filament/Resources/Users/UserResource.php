<?php

namespace App\Filament\Resources\Users;

use App\Domain\Branches\Models\Branch;
use App\Domain\Branches\Models\Brand;
use App\Domain\Customers\Models\Customer;
use App\Domain\Identity\Enums\Role;
use App\Domain\Identity\Enums\UserType;
use App\Domain\Identity\Otp\PhoneNumber;
use App\Domain\Tenancy\TenantContext;
use App\Filament\Actions\SignInAsAction;
use App\Filament\Navigation\AdminNavigationGroup;
use App\Filament\Resources\Users\Pages\CreateUser;
use App\Filament\Resources\Users\Pages\EditUser;
use App\Filament\Resources\Users\Pages\ListUsers;
use App\Models\User;
use BackedEnum;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

/**
 * Staff and drivers, with their roles and where they work. HQ only.
 * Customers sign up themselves in the app; they appear under the filter.
 */
class UserResource extends Resource
{
    protected static ?string $model = User::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedUsers;

    protected static string|UnitEnum|null $navigationGroup = AdminNavigationGroup::People;

    protected static ?string $recordTitleAttribute = 'name';

    public static function getNavigationLabel(): string
    {
        return __('admin_users.nav');
    }

    public static function getModelLabel(): string
    {
        return __('admin_users.model');
    }

    public static function getPluralModelLabel(): string
    {
        return __('admin_users.models');
    }

    public static function getEloquentQuery(): Builder
    {
        $companyId = auth()->user()?->company_id;

        // Staff of my company, plus drivers and customers (company-wide).
        return parent::getEloquentQuery()->where(fn (Builder $query) => $query
            ->where('type', '!=', UserType::Staff->value)
            ->orWhere('company_id', $companyId));
    }

    public static function form(Schema $schema): Schema
    {
        $roleOptions = collect(Role::cases())->mapWithKeys(fn (Role $role) => [$role->value => self::roleLabel($role)]);

        return $schema->components([
            Section::make(__('admin_users.sections.person'))->columns(2)->schema([
                TextInput::make('name')->label(__('admin_common.name'))->required()->maxLength(100),
                TextInput::make('phone')->label(__('admin_common.phone'))->tel()->required()->maxLength(20)
                    ->helperText(__('admin_users.fields.phone_help'))
                    ->dehydrateStateUsing(fn (?string $state) => $state === null ? null : (PhoneNumber::normalize($state) ?? $state))
                    ->regex('/^\+?[0-9٠-٩\s\-()]{8,20}$/u')
                    ->unique(ignoreRecord: true),
                TextInput::make('email')->label(__('admin_users.fields.email'))->email()->maxLength(255)->unique(ignoreRecord: true)
                    ->helperText(__('admin_users.fields.email_help')),
                TextInput::make('password')->label(__('admin_users.fields.password'))->password()->revealable()->minLength(10)
                    ->dehydrated(fn (?string $state) => filled($state))
                    ->helperText(__('admin_users.fields.password_help')),
                Select::make('locale')->label(__('admin_users.fields.locale'))->options(['ar' => 'العربية', 'en' => 'English'])->default('ar')->required(),
                Toggle::make('is_active')->label(__('admin_users.fields.can_sign_in'))->default(true)->inline(false),
            ]),
            // Customers: their date of birth (the birthday treat). They set it
            // once in the app; only HQ can correct it, here.
            Section::make(__('admin_users.sections.customer'))->columns(2)
                ->visible(fn (?User $record) => $record?->type === UserType::Customer)
                ->schema([
                    DatePicker::make('customer_birthday')->label(__('admin_users.fields.birthday'))
                        ->native(false)->displayFormat('j F Y')->closeOnDateSelection()
                        ->minDate('1900-01-01')->maxDate(now()->subYears(13))
                        ->prefixIcon(Heroicon::OutlinedCake)
                        ->helperText(__('admin_users.fields.birthday_help'))
                        ->afterStateHydrated(fn (DatePicker $component, ?User $record) => $component->state(
                            $record?->type === UserType::Customer ? Customer::for($record)->birthday?->format('Y-m-d') : null,
                        ))
                        ->dehydrated(false),
                ]),
            Section::make(__('admin_users.sections.access'))->columns(2)->schema([
                Select::make('role')->label(__('admin_users.fields.role'))
                    ->options($roleOptions)
                    ->required()
                    ->live()
                    ->afterStateHydrated(fn (Select $component, ?User $record) => $component->state($record?->getRoleNames()->first()))
                    ->dehydrated(false),
                Select::make('managedBrands')->label(__('admin_users.fields.managed_brands'))
                    // Explicit columns: Postgres cannot DISTINCT over the json columns.
                    ->relationship('managedBrands', 'name_en', fn (Builder $query) => $query->select(['brands.id', 'brands.name_en']))
                    ->multiple()->preload()
                    ->visible(fn (Get $get) => $get('role') === Role::BrandManager->value),
                Select::make('branches')->label(__('admin_users.fields.branches'))
                    ->relationship('branches', 'name_en', fn (Builder $query) => $query
                        ->select(['branches.id', 'branches.brand_id', 'branches.name_en'])
                        ->with('brand:id,name_en'))
                    ->getOptionLabelFromRecordUsing(fn (Branch $record) => $record->brand->name_en.' › '.$record->name_en)
                    ->multiple()->preload()
                    ->pivotData(fn (Get $get) => ['role' => $get('role') === Role::BranchManager->value ? Role::BranchManager->value : Role::BranchStaff->value])
                    ->visible(fn (Get $get) => in_array($get('role'), [Role::BranchManager->value, Role::BranchStaff->value], true)),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('name')
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['roles', 'branches', 'managedBrands']))
            ->columns([
                TextColumn::make('name')->label(__('admin_common.name'))->searchable()->weight('semibold')->description(fn (User $record) => $record->phone),
                TextColumn::make('roles.name')->label(__('admin_users.fields.role'))->badge()
                    ->formatStateUsing(fn (string $state) => ($role = Role::tryFrom($state)) !== null ? self::roleLabel($role) : $state),
                TextColumn::make('access')->label(__('admin_users.columns.access'))
                    ->state(fn (User $record) => match (true) {
                        $record->hasRole(Role::HqAdmin->value) => __('admin_users.columns.all_brands'),
                        $record->managedBrands->isNotEmpty() => $record->managedBrands->pluck('name_en')->join(', '),
                        $record->branches->isNotEmpty() => $record->branches->pluck('name_en')->join(', '),
                        default => '—',
                    })
                    ->color('gray')->wrap(),
                TextColumn::make('last_login_at')->label(__('admin_users.columns.last_login'))->since()->placeholder(__('admin_common.never'))->sortable(),
                IconColumn::make('is_active')->label(__('admin_common.active'))->boolean(),
            ])
            ->filters([
                SelectFilter::make('type')->label(__('admin_common.type'))->options([
                    UserType::Staff->value => __('admin_users.filters.staff'),
                    UserType::Driver->value => __('admin_users.filters.drivers'),
                    UserType::Customer->value => __('admin_users.filters.customers'),
                ])->default(UserType::Staff->value),
                SelectFilter::make('brand')->label(__('admin_common.brand'))
                    ->options(fn () => Brand::query()->pluck('name_en', 'id'))
                    ->query(fn (Builder $query, array $data) => $query->when($data['value'] ?? null, fn (Builder $query, $brandId) => $query
                        ->where(fn (Builder $query) => $query
                            ->whereHas('managedBrands', fn (Builder $query) => $query->whereKey($brandId))
                            ->orWhereHas('branches', fn (Builder $query) => $query->where('brand_id', $brandId))))),
            ])
            ->recordActions([SignInAsAction::forUser(), EditAction::make()]);
    }

    public static function roleLabel(Role $role): string
    {
        return __("admin_users.roles.{$role->value}");
    }

    /**
     * Applies the chosen role: account type, company and the spatie role.
     */
    public static function applyRole(User $user, ?string $role): void
    {
        $role = Role::tryFrom((string) $role);
        if ($role === null) {
            return;
        }

        $user->forceFill([
            'type' => match ($role) {
                Role::Driver => UserType::Driver,
                Role::Customer => UserType::Customer,
                default => UserType::Staff,
            },
            'company_id' => in_array($role, [Role::Driver, Role::Customer], true) ? $user->company_id : (auth()->user()->company_id ?? $user->company_id),
        ])->save();

        $user->syncRoles([$role->value]);
        app(TenantContext::class)->forget();

        if ($role !== Role::BrandManager) {
            $user->managedBrands()->detach();
        }
        if (! in_array($role, [Role::BranchManager, Role::BranchStaff], true)) {
            $user->branches()->detach();
        } else {
            $user->branches()->updateExistingPivot($user->branches()->pluck('branches.id')->all(), ['role' => $role->value]);
        }
    }

    public static function getPages(): array
    {
        return [
            'index' => ListUsers::route('/'),
            'create' => CreateUser::route('/create'),
            'edit' => EditUser::route('/{record}/edit'),
        ];
    }
}
