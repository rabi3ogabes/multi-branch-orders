<?php

namespace App\Filament\Resources\Branches;

use App\Domain\Branches\Enums\BranchStatus;
use App\Domain\Branches\Models\Branch;
use App\Domain\Branches\Models\Brand;
use App\Domain\Branches\Support\GeoJsonPolygon;
use App\Domain\Branches\Support\OpeningHours;
use App\Filament\Actions\SignInAsAction;
use App\Filament\Navigation\AdminNavigationGroup;
use App\Filament\Resources\Branches\Pages\CreateBranch;
use App\Filament\Resources\Branches\Pages\EditBranch;
use App\Filament\Resources\Branches\Pages\ListBranches;
use App\Filament\Resources\Branches\RelationManagers\ProductOverridesRelationManager;
use App\Filament\Support\HoursField;
use BackedEnum;
use Closure;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Forms\Components\CodeEditor;
use Filament\Forms\Components\CodeEditor\Enums\Language;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Tabs;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Support\Str;
use UnitEnum;

class BranchResource extends Resource
{
    protected static ?string $model = Branch::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBuildingStorefront;

    protected static string|UnitEnum|null $navigationGroup = AdminNavigationGroup::Brands;

    protected static ?int $navigationSort = 2;

    protected static ?string $recordTitleAttribute = 'name_en';

    private const DAYS = ['sat', 'sun', 'mon', 'tue', 'wed', 'thu', 'fri'];

    public static function getNavigationLabel(): string
    {
        return __('admin_catalog.branches.nav');
    }

    public static function getModelLabel(): string
    {
        return __('admin_catalog.branches.model');
    }

    public static function getPluralModelLabel(): string
    {
        return __('admin_catalog.branches.models');
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Tabs::make()->columnSpanFull()->persistTabInQueryString()->tabs([
                Tab::make(__('admin_catalog.branches.tabs.details'))->icon(Heroicon::OutlinedInformationCircle)->columns(2)->schema([
                    Select::make('brand_id')->label(__('admin_common.brand'))
                        ->relationship('brand', 'name_en')
                        ->required()->searchable()->preload()
                        ->disabledOn('edit'),
                    TextInput::make('slug')->label(__('admin_common.slug'))->required()->alphaDash()->maxLength(60)->unique(ignoreRecord: true),
                    TextInput::make('name_en')->label(__('admin_common.name_en'))->required()->maxLength(80)
                        ->live(onBlur: true)
                        ->afterStateUpdated(function (Set $set, ?string $state, string $operation): void {
                            if ($operation === 'create') {
                                $set('slug', Str::slug((string) $state));
                            }
                        }),
                    TextInput::make('name_ar')->label(__('admin_common.name_ar'))->required()->maxLength(80)->extraInputAttributes(['dir' => 'rtl']),
                    TextInput::make('address_en')->label(__('admin_catalog.branches.fields.address_en'))->maxLength(200),
                    TextInput::make('address_ar')->label(__('admin_catalog.branches.fields.address_ar'))->maxLength(200)->extraInputAttributes(['dir' => 'rtl']),
                    TextInput::make('phone')->label(__('admin_common.phone'))->tel()->maxLength(20),
                    TextInput::make('google_review_url')->label(__('admin_catalog.branches.fields.google_review_url'))->url()->maxLength(255)
                        ->helperText(__('admin_catalog.branches.fields.google_review_help')),
                    Toggle::make('is_active')->label(__('admin_common.live_in_app'))->default(true),
                ]),

                Tab::make(__('admin_catalog.branches.tabs.operations'))->icon(Heroicon::OutlinedBolt)->columns(3)->schema([
                    Select::make('status')->label(__('admin_common.status'))->options(self::statusOptions('statuses'))->required()->default(BranchStatus::Open->value)->live(),
                    DateTimePicker::make('paused_until')->label(__('admin_catalog.branches.fields.paused_until'))->seconds(false)
                        ->helperText(__('admin_catalog.branches.fields.paused_until_help'))
                        ->visible(fn (Get $get): bool => self::statusIs($get('status'), BranchStatus::Paused)),
                    TextInput::make('busy_extra_minutes')->label(__('admin_catalog.branches.fields.busy_extra'))->numeric()->minValue(0)->maxValue(120)->default(15)->suffix(__('admin_common.min')),
                    Toggle::make('auto_accept')->label(__('admin_catalog.branches.fields.auto_accept'))
                        ->helperText(__('admin_catalog.branches.fields.auto_accept_help')),
                    TextInput::make('max_parallel_orders')->label(__('admin_catalog.branches.fields.capacity'))->numeric()->minValue(1)->maxValue(200)->default(12)
                        ->helperText(__('admin_catalog.branches.fields.capacity_help')),
                    Select::make('timezone')->label(__('admin_catalog.branches.fields.timezone'))->options(fn () => array_combine(timezone_identifiers_list(), timezone_identifiers_list()))
                        ->searchable()->required()->default('Asia/Qatar'),
                    Section::make(__('admin_catalog.branches.drive_thru.section'))->columnSpanFull()->schema([
                        Toggle::make('drive_thru')->label(__('admin_catalog.branches.drive_thru.offer'))->live()
                            ->helperText(__('admin_catalog.branches.drive_thru.offer_help')),
                        Repeater::make('drive_thru_lanes')->label(__('admin_catalog.branches.drive_thru.lanes'))
                            ->helperText(__('admin_catalog.branches.drive_thru.lanes_help'))
                            ->schema([
                                TextInput::make('en')->label(__('admin_common.name_en'))->placeholder('Lane 1')->maxLength(40),
                                TextInput::make('ar')->label(__('admin_common.name_ar'))->placeholder('المسار 1')->maxLength(40),
                            ])->columns(2)->maxItems(8)->defaultItems(1)->reorderable()
                            ->addActionLabel(__('admin_catalog.branches.drive_thru.add_lane'))
                            ->visible(fn (Get $get): bool => (bool) $get('drive_thru')),
                        Grid::make(2)->visible(fn (Get $get): bool => (bool) $get('drive_thru'))->schema([
                            TextInput::make('drive_thru_approach_m')->label(__('admin_catalog.branches.drive_thru.approach'))
                                ->numeric()->integer()->minValue(200)->maxValue(10000)->default(1500)->required()->suffix(__('admin_catalog.branches.drive_thru.m'))
                                ->helperText(__('admin_catalog.branches.drive_thru.approach_help')),
                            TextInput::make('drive_thru_arrival_m')->label(__('admin_catalog.branches.drive_thru.arrival'))
                                ->numeric()->integer()->minValue(30)->maxValue(500)->default(120)->required()->suffix(__('admin_catalog.branches.drive_thru.m'))
                                ->helperText(__('admin_catalog.branches.drive_thru.arrival_help')),
                        ]),
                    ]),
                ]),

                Tab::make(__('admin_catalog.branches.tabs.hours'))->icon(Heroicon::OutlinedClock)->schema([
                    Section::make(__('admin_catalog.branches.hours.weekly'))
                        ->description(__('admin_catalog.branches.hours.weekly_help'))
                        ->columns(2)
                        ->afterHeader([
                            Action::make('sameEveryDay')->label(__('admin_catalog.branches.hours.copy_saturday'))->link()
                                ->action(function (Get $get, Set $set): void {
                                    foreach (OpeningHours::DAYS as $day) {
                                        $set("opening_hours.{$day}", $get('opening_hours.sat'));
                                    }
                                }),
                        ])
                        ->schema(array_map(
                            fn (string $day) => HoursField::make("opening_hours.{$day}", __("admin_catalog.branches.days.{$day}")),
                            self::DAYS,
                        )),
                    Section::make(__('admin_catalog.branches.hours.holidays'))
                        ->description(__('admin_catalog.branches.hours.holidays_help'))
                        ->schema([
                            Repeater::make('hourExceptions')->hiddenLabel()
                                ->relationship()
                                ->columns(4)
                                ->defaultItems(0)
                                ->addActionLabel(__('admin_catalog.branches.hours.add_date'))
                                ->reorderable(false)
                                ->schema([
                                    DatePicker::make('date')->label(__('admin_catalog.branches.hours.date'))->required(),
                                    Toggle::make('is_closed')->label(__('admin_catalog.branches.hours.closed_all_day'))->default(true)->live()->inline(false),
                                    HoursField::make('hours', __('admin_catalog.branches.hours.special_hours'))
                                        ->hidden(fn (Get $get): bool => (bool) $get('is_closed')),
                                    TextInput::make('note')->label(__('admin_catalog.branches.hours.note'))->placeholder(__('admin_catalog.branches.hours.note_placeholder')),
                                ]),
                        ]),
                ]),

                Tab::make(__('admin_catalog.branches.tabs.location'))->icon(Heroicon::OutlinedMap)->columns(2)->schema([
                    TextInput::make('lat')->label(__('admin_catalog.branches.location.lat'))->numeric()->required()->minValue(-90)->maxValue(90)->live(onBlur: true),
                    TextInput::make('lng')->label(__('admin_catalog.branches.location.lng'))->numeric()->required()->minValue(-180)->maxValue(180)->live(onBlur: true),
                    CodeEditor::make('delivery_zone')
                        ->label(__('admin_catalog.branches.location.zone'))
                        ->language(Language::Json)
                        ->columnSpanFull()
                        ->live(onBlur: true)
                        ->formatStateUsing(fn (mixed $state): ?string => is_array($state) ? json_encode($state, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) : $state)
                        ->dehydrateStateUsing(fn (mixed $state): mixed => self::decodeZone($state))
                        ->rule(fn (): Closure => function (string $attribute, mixed $value, Closure $fail): void {
                            if ($value === null || $value === '') {
                                return;
                            }
                            $decoded = self::decodeZone($value);
                            foreach ($decoded === null ? [__('admin_catalog.branches.location.zone_invalid')] : GeoJsonPolygon::validate($decoded) as $error) {
                                $fail($error);
                            }
                        })
                        ->hintAction(
                            Action::make('drawCircle')->label(__('admin_catalog.branches.location.draw_circle'))->icon(Heroicon::OutlinedViewfinderCircle)
                                ->schema([
                                    TextInput::make('radius_km')->label(__('admin_catalog.branches.location.radius'))->numeric()->minValue(0.5)->maxValue(30)->default(5)->suffix(__('admin_catalog.branches.location.km'))->required(),
                                ])
                                ->action(function (array $data, Get $get, Set $set): void {
                                    if (! is_numeric($get('lat')) || ! is_numeric($get('lng'))) {
                                        return;
                                    }
                                    $zone = GeoJsonPolygon::circle((float) $get('lat'), (float) $get('lng'), (float) $data['radius_km']);
                                    $set('delivery_zone', json_encode($zone, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
                                }),
                        ),
                    View::make('filament.branch-zone-map')
                        ->columnSpanFull()
                        ->viewData(fn (Get $get): array => [
                            'lat' => is_numeric($get('lat')) ? (float) $get('lat') : null,
                            'lng' => is_numeric($get('lng')) ? (float) $get('lng') : null,
                            'zone' => self::decodeZone($get('delivery_zone')),
                        ]),
                ]),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('brand_id')
            ->columns([
                TextColumn::make('name_en')->label(__('admin_common.branch'))->description(fn (Branch $record) => $record->name_ar)->searchable(['name_en', 'name_ar', 'slug'])->weight('semibold'),
                TextColumn::make('brand.name_en')->label(__('admin_common.brand'))->badge()->color('gray')->sortable(),
                TextColumn::make('status')->label(__('admin_common.status'))->badge()
                    ->state(fn (Branch $record) => $record->effectiveStatus()->value)
                    ->formatStateUsing(fn (string $state) => __("admin_catalog.branches.status_short.{$state}"))
                    ->color(fn (string $state) => match ($state) {
                        'open' => 'success', 'busy' => 'warning', 'paused' => 'info', default => 'danger',
                    }),
                IconColumn::make('open_now')->label(__('admin_catalog.branches.columns.open_now'))->boolean()
                    ->state(fn (Branch $record) => $record->hours()->isOpenAt(now())),
                IconColumn::make('auto_accept')->label(__('admin_catalog.branches.columns.auto_accept'))->boolean(),
                TextColumn::make('max_parallel_orders')->label(__('admin_catalog.branches.columns.capacity'))->numeric()->toggleable(isToggledHiddenByDefault: true),
                IconColumn::make('is_active')->label(__('admin_common.live'))->boolean(),
            ])
            ->modifyQueryUsing(fn ($query) => $query->with(['brand', 'hourExceptions']))
            ->filters([
                SelectFilter::make('brand_id')->label(__('admin_common.brand'))->options(fn () => Brand::query()->pluck('name_en', 'id')),
                SelectFilter::make('status')->label(__('admin_common.status'))->options(self::statusOptions('status_short')),
            ])
            ->recordActions([SignInAsAction::forBranch(), EditAction::make()]);
    }

    public static function getRelations(): array
    {
        return [ProductOverridesRelationManager::class];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListBranches::route('/'),
            'create' => CreateBranch::route('/create'),
            'edit' => EditBranch::route('/{record}/edit'),
        ];
    }

    /**
     * @return array<string, mixed>|null
     */
    private static function decodeZone(mixed $state): ?array
    {
        if (is_array($state)) {
            return $state;
        }
        if (! is_string($state) || trim($state) === '') {
            return null;
        }
        $decoded = json_decode($state, true);

        return is_array($decoded) ? $decoded : null;
    }

    /**
     * @return array<string, string>
     */
    private static function statusOptions(string $set): array
    {
        return collect(BranchStatus::cases())
            ->mapWithKeys(fn (BranchStatus $status) => [$status->value => __("admin_catalog.branches.{$set}.{$status->value}")])
            ->all();
    }

    private static function statusIs(mixed $state, BranchStatus $status): bool
    {
        return ($state instanceof BranchStatus ? $state->value : $state) === $status->value;
    }
}
