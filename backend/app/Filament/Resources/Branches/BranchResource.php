<?php

namespace App\Filament\Resources\Branches;

use App\Domain\Branches\Enums\BranchStatus;
use App\Domain\Branches\Models\Branch;
use App\Domain\Branches\Models\Brand;
use App\Domain\Branches\Support\GeoJsonPolygon;
use App\Domain\Branches\Support\OpeningHours;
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

    private const DAY_LABELS = [
        'sat' => 'Saturday', 'sun' => 'Sunday', 'mon' => 'Monday', 'tue' => 'Tuesday',
        'wed' => 'Wednesday', 'thu' => 'Thursday', 'fri' => 'Friday',
    ];

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Tabs::make()->columnSpanFull()->persistTabInQueryString()->tabs([
                Tab::make('Details')->icon(Heroicon::OutlinedInformationCircle)->columns(2)->schema([
                    Select::make('brand_id')->label('Brand')
                        ->relationship('brand', 'name_en')
                        ->required()->searchable()->preload()
                        ->disabledOn('edit'),
                    TextInput::make('slug')->required()->alphaDash()->maxLength(60)->unique(ignoreRecord: true),
                    TextInput::make('name_en')->label('Name (English)')->required()->maxLength(80)
                        ->live(onBlur: true)
                        ->afterStateUpdated(function (Set $set, ?string $state, string $operation): void {
                            if ($operation === 'create') {
                                $set('slug', Str::slug((string) $state));
                            }
                        }),
                    TextInput::make('name_ar')->label('Name (Arabic)')->required()->maxLength(80)->extraInputAttributes(['dir' => 'rtl']),
                    TextInput::make('address_en')->label('Address (English)')->maxLength(200),
                    TextInput::make('address_ar')->label('Address (Arabic)')->maxLength(200)->extraInputAttributes(['dir' => 'rtl']),
                    TextInput::make('phone')->tel()->maxLength(20),
                    TextInput::make('google_review_url')->label('Google review link')->url()->maxLength(255)
                        ->helperText('Happy customers are sent here after delivery.'),
                    Toggle::make('is_active')->label('Live in the app')->default(true),
                ]),

                Tab::make('Operations')->icon(Heroicon::OutlinedBolt)->columns(3)->schema([
                    Select::make('status')->options([
                        BranchStatus::Open->value => 'Open',
                        BranchStatus::Busy->value => 'Busy (longer ETAs)',
                        BranchStatus::Paused->value => 'Paused',
                        BranchStatus::Closed->value => 'Closed',
                    ])->required()->default(BranchStatus::Open->value)->live(),
                    DateTimePicker::make('paused_until')->label('Paused until')->seconds(false)
                        ->helperText('Orders resume on their own at this time.')
                        ->visible(fn (Get $get): bool => self::statusIs($get('status'), BranchStatus::Paused)),
                    TextInput::make('busy_extra_minutes')->label('Busy: extra minutes')->numeric()->minValue(0)->maxValue(120)->default(15)->suffix('min'),
                    Toggle::make('auto_accept')->label('Accept orders automatically')
                        ->helperText('The kitchen tablet confirms nothing; orders go straight to preparing.'),
                    TextInput::make('max_parallel_orders')->label('Kitchen capacity')->numeric()->minValue(1)->maxValue(200)->default(12)
                        ->helperText('Orders in preparation at once before ETAs stretch.'),
                    Select::make('timezone')->options(fn () => array_combine(timezone_identifiers_list(), timezone_identifiers_list()))
                        ->searchable()->required()->default('Asia/Qatar'),
                    Section::make('Drive-thru')->columnSpanFull()->schema([
                        Toggle::make('drive_thru')->label('Offer drive-thru')->live()
                            ->helperText('Customers order ahead, tap “I’m here” when they pull in, and the bag comes to their car.'),
                        Repeater::make('drive_thru_lanes')->label('Lanes')
                            ->helperText('Customers pick the lane they pull into. One lane needs no choice.')
                            ->schema([
                                TextInput::make('en')->label('Name (English)')->placeholder('Lane 1')->maxLength(40),
                                TextInput::make('ar')->label('Name (Arabic)')->placeholder('المسار 1')->maxLength(40),
                            ])->columns(2)->maxItems(8)->defaultItems(1)->reorderable()
                            ->addActionLabel('Add a lane')
                            ->visible(fn (Get $get): bool => (bool) $get('drive_thru')),
                        Grid::make(2)->visible(fn (Get $get): bool => (bool) $get('drive_thru'))->schema([
                            TextInput::make('drive_thru_approach_m')->label('Start the bag when the car is within')
                                ->numeric()->integer()->minValue(200)->maxValue(10000)->default(1500)->required()->suffix('m')
                                ->helperText('For customers who share their location: the board shows the car as close.'),
                            TextInput::make('drive_thru_arrival_m')->label('Check the car in within')
                                ->numeric()->integer()->minValue(30)->maxValue(500)->default(120)->required()->suffix('m')
                                ->helperText('They count as here without tapping “I’m here”. Mind the queue if it is long.'),
                        ]),
                    ]),
                ]),

                Tab::make('Opening hours')->icon(Heroicon::OutlinedClock)->schema([
                    Section::make('Weekly hours')
                        ->description('24-hour times, several shifts separated by commas. A shift may run past midnight (18:00-02:00). Leave empty for closed.')
                        ->columns(2)
                        ->afterHeader([
                            Action::make('sameEveryDay')->label('Copy Saturday to all days')->link()
                                ->action(function (Get $get, Set $set): void {
                                    foreach (OpeningHours::DAYS as $day) {
                                        $set("opening_hours.{$day}", $get('opening_hours.sat'));
                                    }
                                }),
                        ])
                        ->schema(array_map(
                            fn (string $day, string $label) => HoursField::make("opening_hours.{$day}", $label),
                            array_keys(self::DAY_LABELS),
                            self::DAY_LABELS,
                        )),
                    Section::make('Holidays & special days')
                        ->description('These replace the weekly hours for one date.')
                        ->schema([
                            Repeater::make('hourExceptions')->hiddenLabel()
                                ->relationship()
                                ->columns(4)
                                ->defaultItems(0)
                                ->addActionLabel('Add a date')
                                ->reorderable(false)
                                ->schema([
                                    DatePicker::make('date')->required(),
                                    Toggle::make('is_closed')->label('Closed all day')->default(true)->live()->inline(false),
                                    HoursField::make('hours', 'Special hours')
                                        ->hidden(fn (Get $get): bool => (bool) $get('is_closed')),
                                    TextInput::make('note')->placeholder('e.g. Eid al-Fitr'),
                                ]),
                        ]),
                ]),

                Tab::make('Location & zone')->icon(Heroicon::OutlinedMap)->columns(2)->schema([
                    TextInput::make('lat')->label('Latitude')->numeric()->required()->minValue(-90)->maxValue(90)->live(onBlur: true),
                    TextInput::make('lng')->label('Longitude')->numeric()->required()->minValue(-180)->maxValue(180)->live(onBlur: true),
                    CodeEditor::make('delivery_zone')
                        ->label('Delivery zone (GeoJSON Polygon)')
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
                            foreach ($decoded === null ? ['The zone is not valid JSON.'] : GeoJsonPolygon::validate($decoded) as $error) {
                                $fail($error);
                            }
                        })
                        ->hintAction(
                            Action::make('drawCircle')->label('Draw a circle')->icon(Heroicon::OutlinedViewfinderCircle)
                                ->schema([
                                    TextInput::make('radius_km')->label('Radius')->numeric()->minValue(0.5)->maxValue(30)->default(5)->suffix('km')->required(),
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
                TextColumn::make('name_en')->label('Branch')->description(fn (Branch $record) => $record->name_ar)->searchable(['name_en', 'name_ar', 'slug'])->weight('semibold'),
                TextColumn::make('brand.name_en')->label('Brand')->badge()->color('gray')->sortable(),
                TextColumn::make('status')->badge()
                    ->state(fn (Branch $record) => $record->effectiveStatus()->value)
                    ->color(fn (string $state) => match ($state) {
                        'open' => 'success', 'busy' => 'warning', 'paused' => 'info', default => 'danger',
                    }),
                IconColumn::make('open_now')->label('Open now')->boolean()
                    ->state(fn (Branch $record) => $record->hours()->isOpenAt(now())),
                IconColumn::make('auto_accept')->label('Auto-accept')->boolean(),
                TextColumn::make('max_parallel_orders')->label('Capacity')->numeric()->toggleable(isToggledHiddenByDefault: true),
                IconColumn::make('is_active')->label('Live')->boolean(),
            ])
            ->modifyQueryUsing(fn ($query) => $query->with(['brand', 'hourExceptions']))
            ->filters([
                SelectFilter::make('brand_id')->label('Brand')->options(fn () => Brand::query()->pluck('name_en', 'id')),
                SelectFilter::make('status')->options(array_combine(
                    array_column(BranchStatus::cases(), 'value'),
                    array_map('ucfirst', array_column(BranchStatus::cases(), 'value')),
                )),
            ])
            ->recordActions([EditAction::make()]);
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

    private static function statusIs(mixed $state, BranchStatus $status): bool
    {
        return ($state instanceof BranchStatus ? $state->value : $state) === $status->value;
    }
}
