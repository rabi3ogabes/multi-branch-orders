<?php

namespace App\Filament\Resources\Branches\RelationManagers;

use App\Domain\Branches\Models\Branch;
use App\Domain\Menu\Models\BranchProduct;
use App\Domain\Menu\Models\Product;
use App\Filament\Support\Money;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Toggle;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\Rules\Unique;

/**
 * Where this branch differs from the brand menu: its own price, an item it
 * doesn't sell, or "sold out until" (back on the menu automatically).
 */
class ProductOverridesRelationManager extends RelationManager
{
    protected static string $relationship = 'productOverrides';

    public static function getTitle(Model $ownerRecord, string $pageClass): string
    {
        return __('admin_catalog.branches.overrides.title');
    }

    protected static function getModelLabel(): string
    {
        return __('admin_catalog.branches.overrides.model');
    }

    protected static function getPluralModelLabel(): string
    {
        return __('admin_catalog.branches.overrides.models');
    }

    public static function canViewForRecord(Model $ownerRecord, string $pageClass): bool
    {
        return true;
    }

    public function form(Schema $schema): Schema
    {
        /** @var Branch $branch */
        $branch = $this->getOwnerRecord();

        return $schema->columns(2)->components([
            Select::make('product_id')->label(__('admin_common.product'))
                ->options(fn () => Product::where('brand_id', $branch->brand_id)->orderBy('name_en')->pluck('name_en', 'id'))
                ->searchable()->required()->disabledOn('edit')
                ->unique(ignoreRecord: true, modifyRuleUsing: fn (Unique $rule) => $rule->where('branch_id', $branch->id)),
            Money::input('price_override')->label(__('admin_catalog.branches.overrides.price'))->helperText(__('admin_catalog.branches.overrides.price_help')),
            Toggle::make('is_available')->label(__('admin_catalog.branches.overrides.sold_at_branch'))->default(true)->inline(false),
            DateTimePicker::make('out_of_stock_until')->label(__('admin_catalog.branches.overrides.sold_out_until'))->seconds(false)
                ->helperText(__('admin_catalog.branches.overrides.sold_out_until_help')),
        ]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn ($query) => $query->with('product'))
            ->columns([
                TextColumn::make('product.name_en')->label(__('admin_common.product'))->description(fn (BranchProduct $record) => $record->product->name_ar)->searchable(),
                TextColumn::make('product.base_price')->label(__('admin_catalog.branches.overrides.brand_price'))->formatStateUsing(fn ($state) => Money::format($state)),
                TextColumn::make('price_override')->label(__('admin_catalog.branches.overrides.branch_price'))->formatStateUsing(fn ($state) => Money::format($state))->placeholder('—'),
                IconColumn::make('is_available')->label(__('admin_catalog.branches.overrides.sold_here'))->boolean(),
                TextColumn::make('out_of_stock_until')->label(__('admin_catalog.branches.overrides.sold_out_until'))->since()->placeholder('—')
                    ->color(fn (BranchProduct $record) => $record->out_of_stock_until?->isFuture() ? 'danger' : 'gray'),
                IconColumn::make('sold_out')->label(__('admin_catalog.branches.overrides.sold_out_no_end'))->boolean(),
            ])
            ->headerActions([CreateAction::make()->label(__('admin_catalog.branches.overrides.add'))])
            ->recordActions([
                Action::make('soldOutToday')->label(__('admin_catalog.branches.overrides.sold_out_today'))->icon('heroicon-o-no-symbol')->color('danger')
                    ->visible(fn (BranchProduct $record) => $record->inStockAt(now()))
                    ->action(fn (BranchProduct $record) => $record->update(['out_of_stock_until' => now($record->branch->timezone)->endOfDay()])),
                Action::make('backInStock')->label(__('admin_catalog.branches.overrides.back_in_stock'))->icon('heroicon-o-check-circle')->color('success')
                    ->visible(fn (BranchProduct $record) => ! $record->inStockAt(now()))
                    ->action(fn (BranchProduct $record) => $record->update(['out_of_stock_until' => null, 'sold_out' => false])),
                EditAction::make(),
                DeleteAction::make()->label(__('admin_catalog.branches.overrides.remove')),
            ]);
    }
}
