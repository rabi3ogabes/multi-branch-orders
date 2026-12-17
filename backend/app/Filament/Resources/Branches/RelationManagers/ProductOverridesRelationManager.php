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

    protected static ?string $title = 'Menu at this branch';

    public static function canViewForRecord(Model $ownerRecord, string $pageClass): bool
    {
        return true;
    }

    public function form(Schema $schema): Schema
    {
        /** @var Branch $branch */
        $branch = $this->getOwnerRecord();

        return $schema->columns(2)->components([
            Select::make('product_id')->label('Product')
                ->options(fn () => Product::where('brand_id', $branch->brand_id)->orderBy('name_en')->pluck('name_en', 'id'))
                ->searchable()->required()->disabledOn('edit')
                ->unique(ignoreRecord: true, modifyRuleUsing: fn (Unique $rule) => $rule->where('branch_id', $branch->id)),
            Money::input('price_override')->label('Price at this branch')->helperText('Leave empty to use the brand price.'),
            Toggle::make('is_available')->label('Sold at this branch')->default(true)->inline(false),
            DateTimePicker::make('out_of_stock_until')->label('Sold out until')->seconds(false)
                ->helperText('Shows as sold out, then comes back on its own.'),
        ]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn ($query) => $query->with('product'))
            ->columns([
                TextColumn::make('product.name_en')->label('Product')->description(fn (BranchProduct $record) => $record->product->name_ar)->searchable(),
                TextColumn::make('product.base_price')->label('Brand price')->formatStateUsing(fn ($state) => Money::format($state)),
                TextColumn::make('price_override')->label('Branch price')->formatStateUsing(fn ($state) => Money::format($state))->placeholder('—'),
                IconColumn::make('is_available')->label('Sold here')->boolean(),
                TextColumn::make('out_of_stock_until')->label('Sold out until')->since()->placeholder('—')
                    ->color(fn (BranchProduct $record) => $record->out_of_stock_until?->isFuture() ? 'danger' : 'gray'),
                IconColumn::make('sold_out')->label('Sold out (no end)')->boolean(),
            ])
            ->headerActions([CreateAction::make()->label('Add override')])
            ->recordActions([
                Action::make('soldOutToday')->label('Sold out today')->icon('heroicon-o-no-symbol')->color('danger')
                    ->visible(fn (BranchProduct $record) => $record->inStockAt(now()))
                    ->action(fn (BranchProduct $record) => $record->update(['out_of_stock_until' => now($record->branch->timezone)->endOfDay()])),
                Action::make('backInStock')->label('Back in stock')->icon('heroicon-o-check-circle')->color('success')
                    ->visible(fn (BranchProduct $record) => ! $record->inStockAt(now()))
                    ->action(fn (BranchProduct $record) => $record->update(['out_of_stock_until' => null, 'sold_out' => false])),
                EditAction::make(),
                DeleteAction::make()->label('Remove'),
            ]);
    }
}
