<?php

namespace App\Filament\Resources\Drivers;

use App\Domain\Drivers\Enums\DriverStatus;
use App\Domain\Drivers\Enums\Vehicle;
use App\Domain\Drivers\Models\Driver;
use App\Domain\Identity\AppRelease;
use App\Domain\Identity\Enums\ClientApp;
use App\Domain\Identity\Enums\UserType;
use App\Domain\Identity\Models\Device;
use App\Filament\Navigation\AdminNavigationGroup;
use App\Filament\Resources\Drivers\Pages\CreateDriver;
use App\Filament\Resources\Drivers\Pages\EditDriver;
use App\Filament\Resources\Drivers\Pages\ListDrivers;
use App\Filament\Resources\Drivers\RelationManagers\ShiftsRelationManager;
use App\Filament\Support\Money;
use App\Models\User;
use BackedEnum;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use UnitEnum;

/**
 * The company's drivers: status, vehicle, cash in hand and limit, and their
 * shifts with cash reconciliation. HQ admins only; tenant scoping keeps
 * other companies' drivers out.
 */
class DriverResource extends Resource
{
    protected static string|UnitEnum|null $navigationGroup = AdminNavigationGroup::Operations;

    protected static ?string $model = Driver::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedTruck;

    protected static ?int $navigationSort = 2;

    public static function getNavigationLabel(): string
    {
        return __('dispatch_admin.nav.drivers');
    }

    public static function getModelLabel(): string
    {
        return __('dispatch_admin.drivers.model');
    }

    public static function getPluralModelLabel(): string
    {
        return __('dispatch_admin.drivers.models');
    }

    public static function canViewAny(): bool
    {
        $user = auth()->user();

        return $user instanceof User && $user->isHqAdmin() && $user->company_id !== null;
    }

    public static function canCreate(): bool
    {
        return static::canViewAny();
    }

    public static function canEdit(Model $record): bool
    {
        return static::canViewAny();
    }

    public static function canView(Model $record): bool
    {
        return static::canViewAny();
    }

    public static function canDelete(Model $record): bool
    {
        return false;
    }

    public static function canDeleteAny(): bool
    {
        return false;
    }

    public static function getRecordTitle(?Model $record): string|Htmlable|null
    {
        return $record instanceof Driver ? $record->user->name : parent::getRecordTitle($record);
    }

    /**
     * Driver accounts that may get a profile in the signed-in HQ's company:
     * no profile yet, and not tied to another company.
     *
     * @return array<int, string>
     */
    public static function userOptions(): array
    {
        $companyId = auth()->user()?->company_id;

        return User::query()
            ->where('type', UserType::Driver->value)
            ->where(fn (Builder $q) => $q->whereNull('company_id')->orWhere('company_id', $companyId))
            ->whereNotIn('id', Driver::withoutGlobalScopes()->select('user_id'))
            ->orderBy('name')
            ->get(['id', 'name', 'phone'])
            ->mapWithKeys(fn (User $u) => [$u->id => trim($u->name.' · '.$u->phone, ' ·')])
            ->all();
    }

    public static function vehicleLabel(Vehicle $vehicle): string
    {
        return match ($vehicle) {
            Vehicle::Motorbike => __('dispatch_admin.drivers.vehicle.motorbike'),
            Vehicle::Car => __('dispatch_admin.drivers.vehicle.car'),
            Vehicle::Bicycle => __('dispatch_admin.drivers.vehicle.bicycle'),
        };
    }

    public static function statusLabel(DriverStatus $status): string
    {
        return match ($status) {
            DriverStatus::Offline => __('dispatch_admin.drivers.status.offline'),
            DriverStatus::Available => __('dispatch_admin.drivers.status.available'),
            DriverStatus::OnTrip => __('dispatch_admin.drivers.status.on_trip'),
        };
    }

    /** @return array<string, string> */
    public static function vehicleOptions(): array
    {
        return collect(Vehicle::cases())->mapWithKeys(fn (Vehicle $v) => [$v->value => static::vehicleLabel($v)])->all();
    }

    /** @return array<string, string> */
    public static function statusOptions(): array
    {
        return collect(DriverStatus::cases())->mapWithKeys(fn (DriverStatus $s) => [$s->value => static::statusLabel($s)])->all();
    }

    public static function form(Schema $schema): Schema
    {
        $currency = fn (?Driver $record): string => $record->company->currency ?? (string) config('platform.currency');

        return $schema->components([
            Section::make(__('dispatch_admin.drivers.sections.profile'))->columns(2)->schema([
                Select::make('user_id')->label(__('dispatch_admin.drivers.fields.user'))
                    ->helperText(__('dispatch_admin.drivers.fields.user_help'))
                    ->options(fn () => static::userOptions())
                    ->in(fn () => array_keys(static::userOptions()))
                    ->searchable()->required()
                    ->visibleOn('create'),
                Select::make('vehicle')->label(__('dispatch_admin.drivers.fields.vehicle'))
                    ->options(static::vehicleOptions())
                    ->default(Vehicle::Motorbike->value)
                    ->selectablePlaceholder(false)
                    ->required(),
                Toggle::make('active')->label(__('dispatch_admin.drivers.fields.active'))
                    ->helperText(__('dispatch_admin.drivers.fields.active_help'))
                    ->default(true)->inline(false),
            ]),
            Section::make(__('dispatch_admin.drivers.sections.cash'))->columns(2)->schema([
                Money::input('cash_limit')->label(__('dispatch_admin.drivers.fields.cash_limit'))
                    ->prefix($currency)
                    ->helperText(__('dispatch_admin.drivers.fields.cash_limit_help')),
                TextInput::make('cash_in_hand_display')->label(__('dispatch_admin.drivers.fields.cash_in_hand'))
                    ->formatStateUsing(fn (?Driver $record) => Money::formatIn($record->cash_in_hand ?? 0, $record?->company->currency))
                    ->disabled()->dehydrated(false)
                    ->visibleOn('edit'),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('last_seen_at', 'desc')
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['user.driverPhones', 'company']))
            ->columns([
                TextColumn::make('user.name')->label(__('dispatch_admin.drivers.fields.name'))
                    ->searchable()->sortable()->weight('semibold'),
                TextColumn::make('user.phone')->label(__('dispatch_admin.drivers.fields.phone'))
                    ->searchable()->copyable(),
                TextColumn::make('status')->label(__('dispatch_admin.drivers.fields.status'))->badge()
                    ->formatStateUsing(fn (DriverStatus $state) => static::statusLabel($state))
                    ->color(fn (DriverStatus $state) => match ($state) {
                        DriverStatus::Available => 'success',
                        DriverStatus::OnTrip => 'info',
                        DriverStatus::Offline => 'gray',
                    }),
                TextColumn::make('vehicle')->label(__('dispatch_admin.drivers.fields.vehicle'))
                    ->formatStateUsing(fn (Vehicle $state) => static::vehicleLabel($state)),
                TextColumn::make('rating')->label(__('dispatch_admin.drivers.fields.rating'))
                    ->numeric(2)->sortable(),
                TextColumn::make('cash_in_hand')->label(__('dispatch_admin.drivers.fields.cash_in_hand'))
                    ->formatStateUsing(fn (Driver $record) => Money::formatIn($record->cash_in_hand, $record->company->currency))
                    ->color(fn (Driver $record) => $record->cash_limit !== null && $record->cash_in_hand > $record->cash_limit ? 'danger' : null)
                    ->sortable(),
                TextColumn::make('cash_limit')->label(__('dispatch_admin.drivers.fields.cash_limit'))
                    ->formatStateUsing(fn (Driver $record) => Money::formatIn($record->cash_limit, $record->company->currency))
                    ->placeholder(__('dispatch_admin.drivers.fields.no_limit')),
                TextColumn::make('last_seen_at')->label(__('dispatch_admin.drivers.fields.last_seen'))
                    ->since()->sortable()->placeholder(__('dispatch_admin.drivers.fields.never')),
                TextColumn::make('app')->label(__('dispatch_admin.drivers.fields.app'))->badge()
                    ->state(fn (Driver $record): string => self::appLabel($record))
                    ->color(fn (Driver $record): string => match (true) {
                        ! $record->active => 'gray',
                        self::phone($record) === null => 'danger',
                        self::appIsOld($record) => 'warning',
                        default => 'success',
                    })
                    ->tooltip(fn (Driver $record) => match (true) {
                        self::phone($record) === null => __('dispatch_admin.drivers.app.no_alerts_help'),
                        self::appIsOld($record) => __('dispatch_admin.drivers.app.old_help', ['version' => AppRelease::for(ClientApp::Driver)?->version]),
                        default => null,
                    }),
                IconColumn::make('active')->label(__('dispatch_admin.drivers.fields.active'))->boolean(),
            ])
            ->filters([
                SelectFilter::make('status')->label(__('dispatch_admin.drivers.fields.status'))
                    ->options(static::statusOptions()),
                TernaryFilter::make('active')->label(__('dispatch_admin.drivers.fields.active')),
            ])
            ->recordActions([EditAction::make()]);
    }

    /** The phone the driver used last, or null when offers reach no phone. */
    private static function phone(Driver $driver): ?Device
    {
        return $driver->user->driverPhones->first();
    }

    private static function appIsOld(Driver $driver): bool
    {
        return AppRelease::for(ClientApp::Driver)?->isNewerThan(self::phone($driver)?->app_version) ?? false;
    }

    private static function appLabel(Driver $driver): string
    {
        $phone = self::phone($driver);

        return match (true) {
            $phone === null => __('dispatch_admin.drivers.app.no_alerts'),
            $phone->app_version === null => __('dispatch_admin.drivers.app.unknown'),
            self::appIsOld($driver) => __('dispatch_admin.drivers.app.old', ['version' => $phone->app_version]),
            default => $phone->app_version,
        };
    }

    public static function getRelations(): array
    {
        return [ShiftsRelationManager::class];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListDrivers::route('/'),
            'create' => CreateDriver::route('/create'),
            'edit' => EditDriver::route('/{record}/edit'),
        ];
    }
}
