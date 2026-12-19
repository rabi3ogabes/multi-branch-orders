<?php

namespace App\Filament\Resources\Brands;

use App\Domain\Branches\Models\Brand;
use App\Domain\Branches\Models\Company;
use App\Filament\Navigation\AdminNavigationGroup;
use App\Filament\Resources\Brands\Pages\CreateBrand;
use App\Filament\Resources\Brands\Pages\EditBrand;
use App\Filament\Resources\Brands\Pages\ListBrands;
use BackedEnum;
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

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Identity')
                ->description('How the brand appears in the customer app, receipts and messages.')
                ->columns(2)
                ->schema([
                    TextInput::make('name_en')->label('Name (English)')->required()->maxLength(80)
                        ->live(onBlur: true)
                        ->afterStateUpdated(function (Set $set, ?string $state, string $operation): void {
                            if ($operation === 'create') {
                                $set('slug', Str::slug((string) $state));
                            }
                        }),
                    TextInput::make('name_ar')->label('Name (Arabic)')->required()->maxLength(80)->extraInputAttributes(['dir' => 'rtl']),
                    TextInput::make('tagline_en')->label('Tagline (English)')->maxLength(140),
                    TextInput::make('tagline_ar')->label('Tagline (Arabic)')->maxLength(140)->extraInputAttributes(['dir' => 'rtl']),
                    TextInput::make('slug')->required()->alphaDash()->maxLength(60)->unique(ignoreRecord: true)
                        ->helperText('Used in links, e.g. /brands/burger-house.'),
                    Select::make('company_id')->label('Company')
                        ->options(fn () => Company::query()->pluck('name', 'id'))
                        ->default(fn () => auth()->user()?->company_id)
                        ->required()
                        ->visible(fn (): bool => (bool) auth()->user()?->isHqAdmin()),
                ]),
            Section::make('Look')
                ->columns(3)
                ->schema([
                    FileUpload::make('logo_path')->label('Logo')->image()->imageEditor()->disk('public')->directory('brands')->maxSize(2048),
                    FileUpload::make('cover_path')->label('Cover photo')->helperText('Wide food photo (16:9) shown on the brand card and at the top of its store.')->image()->imageEditor()->imageAspectRatio('16:9')->disk('public')->directory('brands/covers')->maxSize(4096)->columnSpan(2),
                    Grid::make(1)->schema([
                        ColorPicker::make('colors.primary')->label('Primary colour')->required()->default('#D98A1F'),
                        ColorPicker::make('colors.secondary')->label('Secondary colour')->default('#1B1B1B'),
                    ]),
                    Grid::make(1)->schema([
                        Toggle::make('is_active')->label('Live in the app')->default(true),
                        TextInput::make('sort')->numeric()->default(0)->helperText('Lower shows first.'),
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
                TextColumn::make('name_en')->label('Brand')->description(fn (Brand $record) => $record->name_ar)->searchable(['name_en', 'name_ar'])->weight('semibold'),
                ColorColumn::make('colors.primary')->label('Colour'),
                TextColumn::make('branches_count')->counts('branches')->label('Branches')->badge(),
                TextColumn::make('products_count')->counts('products')->label('Products')->badge()->color('gray'),
                IconColumn::make('is_active')->label('Live')->boolean(),
            ])
            ->recordActions([EditAction::make()]);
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
