<?php

namespace App\Filament\Resources\Categories;

use App\Domain\Branches\Models\Brand;
use App\Domain\Menu\MenuChoices;
use App\Domain\Menu\Models\Category;
use App\Filament\Navigation\AdminNavigationGroup;
use App\Filament\Resources\Categories\Pages\CreateCategory;
use App\Filament\Resources\Categories\Pages\EditCategory;
use App\Filament\Resources\Categories\Pages\ListCategories;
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
use Filament\Tables\Grouping\Group;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

class CategoryResource extends Resource
{
    protected static ?string $model = Category::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedSquares2x2;

    protected static string|UnitEnum|null $navigationGroup = AdminNavigationGroup::Menu;

    protected static ?int $navigationSort = 1;

    protected static ?string $recordTitleAttribute = 'name_en';

    public static function getNavigationLabel(): string
    {
        return __('admin_catalog.categories.nav');
    }

    public static function getModelLabel(): string
    {
        return __('admin_catalog.categories.model');
    }

    public static function getPluralModelLabel(): string
    {
        return __('admin_catalog.categories.models');
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make()->columns(2)->schema([
                // The brand's shared menu, or a branch's own.
                Select::make('menu')->label(__('admin_access.menus.menu'))
                    ->helperText(__('admin_access.menus.menu_help'))
                    ->options(fn (?Category $record): array => [
                        ...MenuChoices::editable(self::user()),
                        ...($record === null ? [] : [MenuChoices::keyOf($record) => MenuChoices::labelOf($record)]),
                    ])
                    ->afterStateHydrated(function (Select $component, ?Category $record): void {
                        if ($record !== null) {
                            $component->state(MenuChoices::keyOf($record));
                        }
                    })
                    ->required()
                    ->disabledOn('edit'),
                Toggle::make('is_active')->label(__('admin_catalog.categories.shown_on_menu'))->default(true)->inline(false),
                TextInput::make('name_en')->label(__('admin_common.name_en'))->required()->maxLength(60),
                TextInput::make('name_ar')->label(__('admin_common.name_ar'))->required()->maxLength(60)->extraInputAttributes(['dir' => 'rtl']),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('sort')
            ->reorderable('sort')
            // Grouped by brand, named in the admin's language.
            ->defaultGroup(Group::make('brand.name_en')
                ->label(__('admin_common.brand'))
                ->getTitleFromRecordUsing(fn (Category $record): string => $record->brand->localized('name')))
            ->columns([
                TextColumn::make('name_en')->label(__('admin_common.category'))->description(fn (Category $record) => $record->name_ar)->searchable(['name_en', 'name_ar'])->weight('semibold'),
                TextColumn::make('menu')->label(__('admin_access.menus.menu'))
                    ->state(fn (Category $record): string => $record->branch_id === null ? __('admin_access.menus.mode_shared') : MenuChoices::labelOf($record))
                    ->badge()
                    ->color(fn (Category $record): string => $record->branch_id === null ? 'gray' : 'warning'),
                TextColumn::make('products_count')->counts('products')->label(__('admin_common.products'))->badge(),
                IconColumn::make('is_active')->label(__('admin_catalog.categories.shown'))->boolean(),
            ])
            ->filters([
                SelectFilter::make('brand_id')->label(__('admin_common.brand'))->options(fn () => Brand::query()->pluck('name_en', 'id')),
            ])
            ->recordActions([EditAction::make()]);
    }

    /** @return Builder<Category> */
    public static function getEloquentQuery(): Builder
    {
        $query = Category::query();
        MenuChoices::limit($query, self::user());

        return $query;
    }

    private static function user(): ?User
    {
        $user = auth()->user();

        return $user instanceof User ? $user : null;
    }

    public static function getPages(): array
    {
        return [
            'index' => ListCategories::route('/'),
            'create' => CreateCategory::route('/create'),
            'edit' => EditCategory::route('/{record}/edit'),
        ];
    }
}
