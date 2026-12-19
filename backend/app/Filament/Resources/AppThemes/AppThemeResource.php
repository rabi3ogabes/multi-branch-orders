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

    protected static ?string $recordTitleAttribute = 'name_en';

    public static function getNavigationLabel(): string
    {
        return __('admin_themes.nav');
    }

    public static function getModelLabel(): string
    {
        return __('admin_themes.model');
    }

    public static function getPluralModelLabel(): string
    {
        return __('admin_themes.models');
    }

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
                    Section::make(__('admin_themes.sections.occasion'))->columns(2)->schema([
                        Select::make('preset')->label(__('admin_themes.fields.preset'))->required()->live()
                            ->options(self::presetOptions())
                            ->default(ThemePreset::NationalDay->value)
                            ->afterStateUpdated(fn (?string $state, Set $set) => self::applyPreset($state, $set))
                            ->helperText(__('admin_themes.fields.preset_help'))
                            ->columnSpanFull(),
                        TextInput::make('name_en')->label(__('admin_common.name_en'))->required()->maxLength(80),
                        TextInput::make('name_ar')->label(__('admin_common.name_ar'))->required()->maxLength(80),
                        TextInput::make('headline_en')->label(__('admin_themes.fields.headline_en'))->maxLength(120)->live(onBlur: true),
                        TextInput::make('headline_ar')->label(__('admin_themes.fields.headline_ar'))->maxLength(120)->live(onBlur: true),
                    ]),
                    Section::make(__('admin_common.look'))->columns(3)->schema([
                        ColorPicker::make('primary_color')->label(__('admin_themes.fields.primary'))->required()->live()
                            ->regex('/^#[0-9a-fA-F]{6}$/'),
                        ColorPicker::make('accent_color')->label(__('admin_themes.fields.accent'))->required()->live()
                            ->regex('/^#[0-9a-fA-F]{6}$/'),
                        Select::make('icon')->label(__('admin_themes.fields.icon'))->required()->live()
                            ->options(self::iconOptions())
                            ->helperText(__('admin_themes.fields.icon_help')),
                    ]),
                    Section::make(__('admin_themes.sections.when'))->columns(3)->schema([
                        DateTimePicker::make('starts_at')->label(__('admin_themes.fields.starts'))->required()->seconds(false)->timezone('Asia/Qatar'),
                        DateTimePicker::make('ends_at')->label(__('admin_themes.fields.ends'))->required()->seconds(false)->timezone('Asia/Qatar')->after('starts_at'),
                        Toggle::make('is_active')->label(__('admin_themes.fields.on'))->default(true)->inline(false),
                    ]),
                ]),
                Section::make(__('admin_themes.sections.preview'))->columnSpan(['lg' => 1])->schema([
                    Html::make(fn (Get $get) => new HtmlString(view('filament.app-theme.preview', [
                        'primary' => self::hex($get('primary_color'), AppTheme::DEFAULT_PRIMARY),
                        'accent' => self::hex($get('accent_color'), AppTheme::DEFAULT_ACCENT),
                        'headline' => (string) ($get('headline_en') ?: $get('name_en') ?: __('admin_themes.fields.preview_default')),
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
                TextColumn::make('name_en')->label(__('admin_themes.fields.preset'))->weight('semibold')
                    ->description(fn (AppTheme $record) => $record->headline_en),
                ColorColumn::make('primary_color')->label(__('admin_themes.columns.colours'))
                    ->state(fn (AppTheme $record) => [$record->primary_color, $record->accent_color]),
                TextColumn::make('starts_at')->label(__('admin_themes.columns.from'))->dateTime('d M Y, H:i', 'Asia/Qatar')->sortable(),
                TextColumn::make('ends_at')->label(__('admin_themes.columns.until'))->dateTime('d M Y, H:i', 'Asia/Qatar'),
                TextColumn::make('status')->label(__('admin_common.status'))->badge()
                    ->state(fn (AppTheme $record) => self::statusKey($record))
                    ->formatStateUsing(fn (string $state) => __("admin_themes.statuses.{$state}"))
                    ->color(fn (string $state) => match ($state) {
                        'live' => 'success',
                        'scheduled' => 'info',
                        default => 'gray',
                    }),
                ToggleColumn::make('is_active')->label(__('admin_themes.fields.on')),
            ])
            ->recordActions([EditAction::make(), DeleteAction::make()]);
    }

    /** The theme's state, translated: live now, scheduled, ended, off or covered by another. */
    public static function status(AppTheme $theme): string
    {
        return __('admin_themes.statuses.'.self::statusKey($theme));
    }

    /** @return 'off'|'ended'|'scheduled'|'live'|'covered' */
    public static function statusKey(AppTheme $theme): string
    {
        $now = CarbonImmutable::now();
        if (! $theme->is_active) {
            return 'off';
        }
        if ($theme->ends_at->lessThanOrEqualTo($now)) {
            return 'ended';
        }
        if ($theme->starts_at->greaterThan($now)) {
            return 'scheduled';
        }

        return AppTheme::current()?->is($theme) ? 'live' : 'covered';
    }

    /** @return array<string, string> */
    public static function presetOptions(): array
    {
        return collect(ThemePreset::cases())->mapWithKeys(fn (ThemePreset $p) => [$p->value => __("admin_themes.presets.{$p->value}")])->all();
    }

    /** @return array<string, string> */
    public static function iconOptions(): array
    {
        return collect(AppIcon::cases())->mapWithKeys(fn (AppIcon $icon) => [$icon->value => __("admin_themes.icons.{$icon->value}")])->all();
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
