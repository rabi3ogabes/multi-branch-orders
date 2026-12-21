<?php

namespace App\Filament\Resources\Brands;

use App\Domain\Branches\Enums\HeroMotion;
use App\Domain\Branches\Models\Brand;
use App\Domain\Branches\Models\Company;
use App\Filament\Actions\SignInAsAction;
use App\Filament\Navigation\AdminNavigationGroup;
use App\Filament\Resources\Brands\Pages\CreateBrand;
use App\Filament\Resources\Brands\Pages\EditBrand;
use App\Filament\Resources\Brands\Pages\ListBrands;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Forms\Components\ColorPicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\ColorColumn;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Support\Str;
use UnitEnum;

class BrandResource extends Resource
{
    protected static ?string $model = Brand::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedSparkles;

    protected static string|UnitEnum|null $navigationGroup = AdminNavigationGroup::Brands;

    protected static ?int $navigationSort = 1;

    protected static ?string $recordTitleAttribute = 'name_en';

    public static function getNavigationLabel(): string
    {
        return __('admin_catalog.brands.nav');
    }

    public static function getModelLabel(): string
    {
        return __('admin_catalog.brands.model');
    }

    public static function getPluralModelLabel(): string
    {
        return __('admin_catalog.brands.models');
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make(__('admin_catalog.brands.sections.identity'))
                ->description(__('admin_catalog.brands.sections.identity_help'))
                ->columns(2)
                ->schema([
                    TextInput::make('name_en')->label(__('admin_common.name_en'))->required()->maxLength(80)
                        ->live(onBlur: true)
                        ->afterStateUpdated(function (Set $set, ?string $state, string $operation): void {
                            if ($operation === 'create') {
                                $set('slug', Str::slug((string) $state));
                            }
                        }),
                    TextInput::make('name_ar')->label(__('admin_common.name_ar'))->required()->maxLength(80)->extraInputAttributes(['dir' => 'rtl']),
                    TextInput::make('tagline_en')->label(__('admin_catalog.brands.fields.tagline_en'))->maxLength(140),
                    TextInput::make('tagline_ar')->label(__('admin_catalog.brands.fields.tagline_ar'))->maxLength(140)->extraInputAttributes(['dir' => 'rtl']),
                    TextInput::make('slug')->label(__('admin_common.slug'))->required()->alphaDash()->maxLength(60)->unique(ignoreRecord: true)
                        ->helperText(__('admin_catalog.brands.fields.slug_help')),
                    Select::make('company_id')->label(__('admin_catalog.brands.fields.company'))
                        ->options(fn () => Company::query()->pluck('name', 'id'))
                        ->default(fn () => auth()->user()?->company_id)
                        ->required()
                        ->visible(fn (): bool => (bool) auth()->user()?->isHqAdmin()),
                ]),
            Section::make(__('admin_common.look'))
                ->columns(3)
                ->schema([
                    FileUpload::make('logo_path')->label(__('admin_catalog.brands.fields.logo'))->image()->imageEditor()->disk('public')->directory('brands')->maxSize(2048),
                    FileUpload::make('cover_path')->label(__('admin_catalog.brands.fields.cover'))->helperText(__('admin_catalog.brands.fields.cover_help'))->image()->imageEditor()->imageAspectRatio('16:9')->disk('public')->directory('brands/covers')->maxSize(4096)->columnSpan(2),
                    Grid::make(1)->schema([
                        ColorPicker::make('colors.primary')->label(__('admin_catalog.brands.fields.primary'))->required()->default('#D98A1F'),
                        ColorPicker::make('colors.secondary')->label(__('admin_catalog.brands.fields.secondary'))->default('#1B1B1B'),
                    ]),
                    Select::make('hero_motion')->label(__('admin_catalog.brands.fields.hero_motion'))
                        ->options(HeroMotion::options())
                        ->placeholder(__('admin_catalog.brands.fields.hero_motion_auto'))
                        ->helperText(__('admin_catalog.brands.fields.hero_motion_help'))
                        ->native(false),
                    Grid::make(1)->schema([
                        Toggle::make('is_active')->label(__('admin_common.live_in_app'))->default(true),
                        TextInput::make('sort')->label(__('admin_common.sort'))->numeric()->default(0)->helperText(__('admin_catalog.brands.fields.sort_help')),
                    ]),
                ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('sort')
            ->reorderable('sort')
            ->columns([
                ImageColumn::make('logo_path')->label('')->disk('public')->circular()->size(36),
                TextColumn::make('name_en')->label(__('admin_common.brand'))->description(fn (Brand $record) => $record->name_ar)->searchable(['name_en', 'name_ar'])->weight('semibold'),
                ColorColumn::make('colors.primary')->label(__('admin_catalog.brands.columns.colour')),
                TextColumn::make('branches_count')->counts('branches')->label(__('admin_common.branches'))->badge(),
                TextColumn::make('products_count')->counts('products')->label(__('admin_common.products'))->badge()->color('gray'),
                IconColumn::make('is_active')->label(__('admin_common.live'))->boolean(),
            ])
            ->recordActions([self::printKitAction(), SignInAsAction::forBrand(), EditAction::make()]);
    }

    /** Opens the brand's counter sign and stickers in a new tab, ready to print. */
    public static function printKitAction(): Action
    {
        return Action::make('printKit')
            ->label(__('admin_catalog.brands.print_kit.action'))
            ->icon(Heroicon::OutlinedQrCode)
            ->color('gray')
            ->url(fn (Brand $record): string => route('filament.admin.brands.print-kit', ['brand' => $record]))
            ->openUrlInNewTab();
    }

    public static function getPages(): array
    {
        return [
            'index' => ListBrands::route('/'),
            'create' => CreateBrand::route('/create'),
            'edit' => EditBrand::route('/{record}/edit'),
        ];
    }
}
