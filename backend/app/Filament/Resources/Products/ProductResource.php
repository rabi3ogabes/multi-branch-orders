<?php

namespace App\Filament\Resources\Products;

use App\Domain\Access\AccessRequests;
use App\Domain\Access\Enums\RequestType;
use App\Domain\Branches\Models\Brand;
use App\Domain\Identity\Enums\Role;
use App\Domain\Menu\MenuChoices;
use App\Domain\Menu\Models\Category;
use App\Domain\Menu\Models\Product;
use App\Domain\Orders\Enums\OrderType;
use App\Filament\Navigation\AdminNavigationGroup;
use App\Filament\Resources\Products\Pages\CreateProduct;
use App\Filament\Resources\Products\Pages\EditProduct;
use App\Filament\Resources\Products\Pages\ListProducts;
use App\Filament\Support\Money;
use App\Models\User;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Actions\ReplicateAction;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Grouping\Group;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Gate;
use UnitEnum;

class ProductResource extends Resource
{
    protected static ?string $model = Product::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCake;

    protected static string|UnitEnum|null $navigationGroup = AdminNavigationGroup::Menu;

    protected static ?int $navigationSort = 2;

    protected static ?string $recordTitleAttribute = 'name_en';

    public static function getNavigationLabel(): string
    {
        return __('admin_catalog.products.nav');
    }

    public static function getModelLabel(): string
    {
        return __('admin_catalog.products.model');
    }

    public static function getPluralModelLabel(): string
    {
        return __('admin_catalog.products.models');
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Grid::make(3)->columnSpanFull()->schema([
                Section::make(__('admin_common.product'))->columnSpan(2)->columns(2)->schema([
                    Select::make('category_id')->label(__('admin_common.category'))
                        ->options(fn (?Product $record): array => self::categoryOptions($record))
                        ->searchable()->required()->columnSpanFull(),
                    TextInput::make('name_en')->label(__('admin_common.name_en'))->required()->maxLength(80),
                    TextInput::make('name_ar')->label(__('admin_common.name_ar'))->required()->maxLength(80)->extraInputAttributes(['dir' => 'rtl']),
                    Textarea::make('description_en')->label(__('admin_catalog.products.fields.description_en'))->rows(3)->maxLength(500),
                    Textarea::make('description_ar')->label(__('admin_catalog.products.fields.description_ar'))->rows(3)->maxLength(500)->extraInputAttributes(['dir' => 'rtl']),
                ]),
                Section::make(__('admin_catalog.products.sections.price_kitchen'))->columnSpan(1)->schema([
                    Money::input('base_price')->label(__('admin_catalog.products.fields.price'))->required(),
                    TextInput::make('prep_minutes')->label(__('admin_catalog.products.fields.prep'))->numeric()->minValue(1)->maxValue(120)->default(10)->suffix(__('admin_common.min'))
                        ->helperText(__('admin_catalog.products.fields.prep_help')),
                    TextInput::make('calories')->label(__('admin_catalog.products.fields.calories'))->numeric()->minValue(0)->suffix(__('admin_catalog.products.fields.kcal')),
                    Toggle::make('is_featured')->label(__('admin_catalog.products.fields.featured')),
                    Toggle::make('is_active')->label(__('admin_catalog.products.fields.on_the_menu'))->default(true),
                    CheckboxList::make('channels')->label(__('admin_access.menus.channels'))
                        ->helperText(__('admin_access.menus.channels_help'))
                        ->options(collect(OrderType::cases())->mapWithKeys(fn (OrderType $t): array => [$t->value => __('admin_access.menus.channel_'.$t->value)])->all()),
                ]),
            ]),
            Section::make(__('admin_catalog.products.sections.photo'))->collapsible()->schema([
                FileUpload::make('image_path')->hiddenLabel()->image()->imageEditor()->imageAspectRatio('4:3')
                    ->disk('public')->directory('products')->maxSize(4096),
            ]),
            Section::make(__('admin_catalog.products.sections.choices'))
                ->description(__('admin_catalog.products.sections.choices_help'))
                ->schema([
                    Repeater::make('optionGroups')->hiddenLabel()
                        ->relationship()
                        ->orderColumn('sort')
                        ->reorderableWithButtons()
                        ->collapsible()
                        ->cloneable()
                        ->defaultItems(0)
                        ->addActionLabel(__('admin_catalog.products.choices.add_group'))
                        ->itemLabel(fn (array $state): ?string => self::choiceGroupLabel($state))
                        ->columns(4)
                        ->schema([
                            TextInput::make('name_en')->label(__('admin_common.name_en'))->required(),
                            TextInput::make('name_ar')->label(__('admin_common.name_ar'))->required()->extraInputAttributes(['dir' => 'rtl']),
                            TextInput::make('min_select')->label(__('admin_catalog.products.choices.min'))->numeric()->minValue(0)->default(0)->required(),
                            TextInput::make('max_select')->label(__('admin_catalog.products.choices.max'))->numeric()->minValue(1)->default(1)->required()->gte('min_select'),
                            Repeater::make('options')->label(__('admin_catalog.products.choices.options'))
                                ->relationship()
                                ->orderColumn('sort')
                                ->columnSpanFull()
                                ->columns(5)
                                ->defaultItems(1)
                                ->addActionLabel(__('admin_catalog.products.choices.add_option'))
                                ->table([
                                    Repeater\TableColumn::make(__('admin_catalog.products.choices.english')),
                                    Repeater\TableColumn::make(__('admin_catalog.products.choices.arabic')),
                                    Repeater\TableColumn::make(__('admin_catalog.products.choices.extra_price')),
                                    Repeater\TableColumn::make(__('admin_catalog.products.choices.default')),
                                    Repeater\TableColumn::make(__('admin_common.active')),
                                ])
                                ->schema([
                                    TextInput::make('name_en')->required(),
                                    TextInput::make('name_ar')->required()->extraInputAttributes(['dir' => 'rtl']),
                                    Money::input('price_delta')->minValue(null)->default(0),
                                    Toggle::make('is_default'),
                                    Toggle::make('is_active')->default(true),
                                ]),
                        ]),
                ]),
        ]);
    }

    /**
     * Categories the account can put dishes in, named with their menu; on
     * edit, the dish's own category too.
     *
     * @return array<int, string>
     */
    private static function categoryOptions(?Product $record): array
    {
        $user = self::user();

        $query = Category::query();
        MenuChoices::limit($query, $user);

        return $query->with('brand')->orderBy('brand_id')->orderBy('branch_id')->orderBy('sort')->get()
            ->filter(fn (Category $c): bool => $c->id === $record?->category_id || ($user !== null && Gate::forUser($user)->allows('update', $c)))
            ->mapWithKeys(fn (Category $c): array => [$c->id => MenuChoices::labelOf($c).' › '.$c->localized('name')])
            ->all();
    }

    private static function user(): ?User
    {
        $user = auth()->user();

        return $user instanceof User ? $user : null;
    }

    /** @return Builder<Product> */
    public static function getEloquentQuery(): Builder
    {
        $query = Product::query();
        MenuChoices::limit($query, self::user());

        return $query;
    }

    /**
     * "Size · required, up to 1" for a choice group's collapsed header.
     *
     * @param  array<string, mixed>  $state
     */
    private static function choiceGroupLabel(array $state): ?string
    {
        if (empty($state['name_en'])) {
            return null;
        }
        $label = __('admin_catalog.products.choices.item_label', [
            'name' => $state['name_en'],
            'rule' => __('admin_catalog.products.choices.'.(($state['min_select'] ?? 0) > 0 ? 'required' : 'optional')),
            'max' => $state['max_select'] ?? 1,
        ]);

        return is_string($label) ? $label : null;
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('sort')
            ->reorderable('sort')
            // Grouped by category, named in the admin's language.
            ->defaultGroup(Group::make('category.name_en')
                ->label(__('admin_common.category'))
                ->getTitleFromRecordUsing(fn (Product $record): string => $record->category->localized('name')))
            ->modifyQueryUsing(fn ($query) => $query->with(['category', 'brand']))
            ->columns([
                ImageColumn::make('image_path')->label('')->disk('public')->square()->size(44),
                TextColumn::make('name_en')->label(__('admin_common.product'))->description(fn (Product $record) => $record->name_ar)->searchable(['name_en', 'name_ar'])->weight('semibold'),
                TextColumn::make('brand.name_en')->label(__('admin_common.brand'))->badge()->color('gray')
                    ->description(fn (Product $record): ?string => $record->branch_id === null ? null : __('admin_access.menus.mode_own').' · '.$record->category->localized('name')),
                TextColumn::make('base_price')->label(__('admin_catalog.products.fields.price'))->formatStateUsing(fn ($state) => Money::format($state))->sortable(),
                TextColumn::make('prep_minutes')->label(__('admin_catalog.products.columns.prep'))->suffix(' '.__('admin_common.min'))->sortable(),
                IconColumn::make('is_featured')->label(__('admin_catalog.products.fields.featured'))->boolean(),
                IconColumn::make('is_active')->label(__('admin_catalog.products.columns.on_menu'))->boolean(),
            ])
            ->filters([
                SelectFilter::make('brand_id')->label(__('admin_common.brand'))->options(fn () => Brand::query()->pluck('name_en', 'id')),
                SelectFilter::make('category_id')->label(__('admin_common.category'))->relationship('category', 'name_en'),
            ])
            ->recordActions([
                self::suggestAction(),
                ReplicateAction::make()->label(__('admin_catalog.products.duplicate'))
                    ->mutateRecordDataUsing(fn (array $data) => [...$data, 'name_en' => $data['name_en'].' (copy)', 'is_active' => false]),
                EditAction::make(),
            ]);
    }

    /**
     * A branch manager can't edit the shared menu: they suggest the change to HQ.
     */
    public static function suggestAction(): Action
    {
        return Action::make('suggest')
            ->label(__('admin_access.menus.suggest'))
            ->icon(Heroicon::OutlinedChatBubbleLeftEllipsis)
            ->color('gray')
            ->modalHeading(fn (Product $record): string => __('admin_access.menus.suggest_heading', ['dish' => $record->localized('name')]))
            ->modalDescription(__('admin_access.menus.suggest_hint'))
            ->modalSubmitActionLabel(__('admin_access.page.send'))
            ->schema([
                Textarea::make('message')->label(__('admin_access.menus.suggest_field'))->rows(4)->required()->maxLength(2000),
            ])
            ->visible(fn (Product $record): bool => self::user()?->hasRole(Role::BranchManager->value) === true
                && $record->branch_id === null
                && ! Gate::allows('update', $record))
            ->action(function (Product $record, array $data): void {
                $user = self::user();
                if ($user === null) {
                    return;
                }
                $branchId = $user->branches()->where('branches.brand_id', $record->brand_id)->value('branches.id');
                app(AccessRequests::class)->submit(
                    $user,
                    RequestType::Feature,
                    __('admin_access.menus.suggest_subject', ['dish' => $record->localized('name')]),
                    (string) $data['message'],
                    branchId: $branchId === null ? null : (int) $branchId,
                    payload: ['product_id' => $record->id],
                );
                Notification::make()->success()->title(__('admin_access.page.sent'))->body(__('admin_access.page.sent_hint'))->send();
            });
    }

    public static function getPages(): array
    {
        return [
            'index' => ListProducts::route('/'),
            'create' => CreateProduct::route('/create'),
            'edit' => EditProduct::route('/{record}/edit'),
        ];
    }
}
