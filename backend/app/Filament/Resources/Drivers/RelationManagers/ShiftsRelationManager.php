<?php

namespace App\Filament\Resources\Drivers\RelationManagers;

use App\Domain\Dispatch\CashLedger;
use App\Domain\Drivers\Models\Driver;
use App\Domain\Drivers\Models\DriverShift;
use App\Filament\Support\Money;
use App\Models\User;
use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * A driver's shifts, newest first, with the cash they collected. When a
 * shift has ended, HQ counts the cash handed in and reconciles it once.
 */
class ShiftsRelationManager extends RelationManager
{
    protected static string $relationship = 'shifts';

    public static function getTitle(Model $ownerRecord, string $pageClass): string
    {
        return __('dispatch_admin.shifts.title');
    }

    public function isReadOnly(): bool
    {
        return false;
    }

    public function table(Table $table): Table
    {
        /** @var Driver $driver */
        $driver = $this->getOwnerRecord();
        $currency = $driver->company->currency;
        $money = fn (string $column) => fn (DriverShift $record) => Money::formatIn($record->{$column}, $currency);

        return $table
            ->defaultSort('started_at', 'desc')
            ->modifyQueryUsing(fn (Builder $query) => $query->with('reconciler'))
            ->columns([
                TextColumn::make('started_at')->label(__('dispatch_admin.shifts.started'))->dateTime('d M Y, H:i')->sortable(),
                TextColumn::make('ended_at')->label(__('dispatch_admin.shifts.ended'))->dateTime('H:i')
                    ->placeholder(__('dispatch_admin.shifts.open')),
                TextColumn::make('orders_count')->label(__('dispatch_admin.shifts.orders'))->numeric(),
                TextColumn::make('distance_km')->label(__('dispatch_admin.shifts.distance'))->numeric(1)->suffix(' km'),
                TextColumn::make('earnings')->label(__('dispatch_admin.shifts.earnings'))->formatStateUsing($money('earnings')),
                TextColumn::make('cash_collected')->label(__('dispatch_admin.shifts.cash_collected'))->formatStateUsing($money('cash_collected')),
                TextColumn::make('cash_handed_in')->label(__('dispatch_admin.shifts.cash_handed_in'))->formatStateUsing($money('cash_handed_in')),
                TextColumn::make('reconciled_at')->label(__('dispatch_admin.shifts.reconciled'))->since()
                    ->description(fn (DriverShift $record) => $record->reconciler === null ? null : __('dispatch_admin.shifts.reconciled_by', ['name' => $record->reconciler->name]))
                    ->placeholder(__('dispatch_admin.shifts.not_reconciled'))
                    ->color(fn (DriverShift $record) => $record->isReconciled() ? 'success' : null),
            ])
            ->recordActions([
                Action::make('reconcile')
                    ->label(__('dispatch_admin.shifts.reconcile'))
                    ->icon(Heroicon::OutlinedBanknotes)
                    ->color('success')
                    ->disabled(fn (DriverShift $record) => $record->isOpen() || $record->isReconciled())
                    ->modalHeading(fn (DriverShift $record) => __('dispatch_admin.shifts.reconcile_heading', ['date' => $record->started_at->format('d M Y')]))
                    ->modalDescription(fn (DriverShift $record): string => __('dispatch_admin.shifts.reconcile_description', [
                        'collected' => Money::formatIn($record->cash_collected, $currency),
                        'handed' => Money::formatIn($record->cash_handed_in, $currency),
                    ]))
                    ->modalSubmitActionLabel(__('dispatch_admin.shifts.reconcile'))
                    ->fillForm(fn (DriverShift $record) => ['amount' => max(0, $record->cash_collected - $record->cash_handed_in)])
                    ->schema([
                        Money::input('amount')->label(__('dispatch_admin.shifts.amount'))->prefix($currency)->required(),
                        Textarea::make('notes')->label(__('dispatch_admin.shifts.notes'))->rows(2)->maxLength(500),
                    ])
                    ->action(function (DriverShift $record, array $data) use ($driver, $currency): void {
                        abort_if($record->isOpen() || $record->isReconciled(), 409);
                        /** @var User $by */
                        $by = auth()->user();
                        $amount = (int) $data['amount'];
                        $notes = filled($data['notes'] ?? null) ? (string) $data['notes'] : null;

                        app(CashLedger::class)->handIn($record, $amount, $by, $notes);
                        $driver->refresh();

                        Notification::make()->success()
                            ->title(__('dispatch_admin.shifts.reconciled_done'))
                            ->body(__('dispatch_admin.shifts.reconciled_body', [
                                'amount' => Money::formatIn($amount, $currency),
                                'balance' => Money::formatIn($driver->cash_in_hand, $currency),
                            ]))
                            ->send();
                    }),
            ]);
    }
}
