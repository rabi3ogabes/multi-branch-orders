<?php

namespace App\Filament\Resources\AppThemes;

use App\Domain\Branding\AppIcon;
use App\Domain\Branding\AppTheme;
use App\Domain\Branding\ThemePreset;
use App\Domain\Marketing\Campaigns\MarketingAccess;
use App\Filament\Navigation\AdminNavigationGroup;
use App\Filament\Resources\AppThemes\Pages\CreateAppTheme;
use App\Filament\Resources\AppThemes\Pages\EditAppTheme;
use App\Filament\Resources\AppThemes\Pages\ListAppThemes;
use App\Models\User;
use BackedEnum;
use Carbon\CarbonImmutable;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\ColorPicker;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Html;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\ColorColumn;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ToggleColumn;
use Filament\Tables\Table;
use Illuminate\Support\HtmlString;
use UnitEnum;

/**
 * Event themes: HQ dresses the store for Qatar's occasions. Picking an
 * occasion fills in its colours, banner, icon and next dates; the live
 * preview shows the result before saving. The store wears a theme only
 * inside its dates; outside every window it is Sufra's own maroon and gold.
 */
class AppThemeResource extends Resource
{
    protected static string|UnitEnum|null $navigationGroup = AdminNavigationGroup::Marketing;

    protected static ?string $model = AppTheme::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedSparkles;

    protected static ?int $navigationSort = 6;

    protected static ?string $modelLabel = 'event theme';

    protected static ?string $recordTitleAttribute = 'name_en';

    public static function canViewAny(): bool
    {
        $user = auth()->user();

        return $user instanceof User && MarketingAccess::isHq($user);
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Grid::make(['default' => 1, 'lg' => 3])->schema([
                Grid::make(1)->columnSpan(['lg' => 2])->schema([
                    Section::make('Occasion')->columns(2)->schema([
                        Select::make('preset')->label('Occasion')->required()->live()
                            ->options(ThemePreset::options())
                            ->default(ThemePreset::NationalDay->value)
                            ->afterStateUpdated(fn (?string $state, Set $set) => self::applyPreset($state, $set))
                            ->helperText('Picks its colours, banner, icon and next dates. Change anything after.')
                            ->columnSpanFull(),
                        TextInput::make('name_en')->label('Name (English)')->required()->maxLength(80),
                        TextInput::make('name_ar')->label('Name (Arabic)')->required()->maxLength(80),
                        TextInput::make('headline_en')->label('Banner (English)')->maxLength(120)->live(onBlur: true),
                        TextInput::make('headline_ar')->label('Banner (Arabic)')->maxLength(120)->live(onBlur: true),
                    ]),
                    Section::make('Look')->columns(3)->schema([
                        ColorPicker::make('primary_color')->label('Main colour')->required()->live()
                            ->regex('/^#[0-9a-fA-F]{6}$/'),
                        ColorPicker::make('accent_color')->label('Accent')->required()->live()
                            ->regex('/^#[0-9a-fA-F]{6}$/'),
                        Select::make('icon')->label('App icon')->required()->live()
                            ->options(AppIcon::options())
                            ->helperText('Changes on customers\' Android phones the next time they open the app.'),
                    ]),
                    Section::make('When')->columns(3)->schema([
                        DateTimePicker::make('starts_at')->label('Starts (Doha time)')->required()->seconds(false)->timezone('Asia/Qatar'),
                        DateTimePicker::make('ends_at')->label('Ends (Doha time)')->required()->seconds(false)->timezone('Asia/Qatar')->after('starts_at'),
                        Toggle::make('is_active')->label('On')->default(true)->inline(false),
                    ]),
                ]),
                Section::make('Preview')->columnSpan(['lg' => 1])->schema([
                    Html::make(fn (Get $get) => new HtmlString(view('filament.app-theme.preview', [
                        'primary' => self::hex($get('primary_color'), AppTheme::DEFAULT_PRIMARY),
                        'accent' => self::hex($get('accent_color'), AppTheme::DEFAULT_ACCENT),
                        'headline' => (string) ($get('headline_en') ?: $get('name_en') ?: 'Your banner'),
                        'headlineAr' => (string) ($get('headline_ar') ?: $get('name_ar') ?: ''),
                        'icon' => asset((AppIcon::tryFrom((string) $get('icon')) ?? AppIcon::Default)->preview()),
                    ])->render())),
                ]),
            ]),
        ]);
    }

    /** Fills the form from an occasion's look and its next dates. */
    public static function applyPreset(?string $state, callable $set): void
    {
        $preset = ThemePreset::tryFrom((string) $state);
        if ($preset === null) {
            return;
        }
        foreach ($preset->look() as $field => $value) {
            $set($field, $value);
        }
        $window = $preset->nextWindow();
        if ($window !== null) {
            $set('starts_at', $window[0]->utc()->format('Y-m-d H:i:s'));
            $set('ends_at', $window[1]->utc()->format('Y-m-d H:i:s'));
        }
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('starts_at')
            ->columns([
                ImageColumn::make('icon')->label('')->state(fn (AppTheme $record) => asset($record->icon->preview()))->imageSize(36)->circular(false),
                TextColumn::make('name_en')->label('Occasion')->weight('semibold')
                    ->description(fn (AppTheme $record) => $record->headline_en),
                ColorColumn::make('primary_color')->label('Colours')
                    ->state(fn (AppTheme $record) => [$record->primary_color, $record->accent_color]),
                TextColumn::make('starts_at')->label('From')->dateTime('d M Y, H:i', 'Asia/Qatar')->sortable(),
                TextColumn::make('ends_at')->label('Until')->dateTime('d M Y, H:i', 'Asia/Qatar'),
                TextColumn::make('status')->badge()
                    ->state(fn (AppTheme $record) => self::status($record))
                    ->color(fn (string $state) => match ($state) {
                        'Live now' => 'success',
                        'Scheduled' => 'info',
                        default => 'gray',
                    }),
                ToggleColumn::make('is_active')->label('On'),
            ])
            ->recordActions([EditAction::make(), DeleteAction::make()]);
    }

    public static function status(AppTheme $theme): string
    {
        $now = CarbonImmutable::now();
        if (! $theme->is_active) {
            return 'Off';
        }
        if ($theme->ends_at->lessThanOrEqualTo($now)) {
            return 'Ended';
        }
        if ($theme->starts_at->greaterThan($now)) {
            return 'Scheduled';
        }

        return AppTheme::current()?->is($theme) ? 'Live now' : 'Covered';
    }

    /** Adds the coming twelve months of Qatar occasions; see AppTheme::planYear(). */
    public static function planYear(?CarbonImmutable $from = null): int
    {
        return AppTheme::planYear($from);
    }

    private static function hex(mixed $value, string $fallback): string
    {
        return is_string($value) && preg_match('/^#[0-9a-fA-F]{6}$/', $value) === 1 ? $value : $fallback;
    }

    public static function getPages(): array
    {
        return [
            'index' => ListAppThemes::route('/'),
            'create' => CreateAppTheme::route('/create'),
            'edit' => EditAppTheme::route('/{record}/edit'),
        ];
    }
}
