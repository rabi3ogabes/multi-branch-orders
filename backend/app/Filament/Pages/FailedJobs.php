<?php

namespace App\Filament\Pages;

use App\Domain\Ops\Models\FailedJob;
use App\Filament\Navigation\AdminNavigationGroup;
use App\Models\User;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\BulkAction;
use Filament\Actions\BulkActionGroup;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Table;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Artisan;
use UnitEnum;

/**
 * The dead-letter list: jobs that failed after all their tries, newest
 * first, with Retry (queue:retry) and Forget (queue:forget), one by one or
 * in bulk. HQ admins only. The job's data and stack trace are not shown
 * (see FailedJob::errorSummary).
 */
class FailedJobs extends Page implements HasTable
{
    protected static string|UnitEnum|null $navigationGroup = AdminNavigationGroup::Settings;

    use InteractsWithTable;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedExclamationTriangle;

    protected static ?int $navigationSort = 90;

    protected static ?string $slug = 'failed-jobs';

    protected string $view = 'filament.pages.failed-jobs';

    public static function canAccess(): bool
    {
        $user = auth()->user();
        $panel = filament()->getPanel('admin');

        return $user instanceof User && $panel !== null && $user->canAccessPanel($panel) && $user->isHqAdmin();
    }

    public static function getNavigationLabel(): string
    {
        return __('ops.failed_jobs.nav.label');
    }

    public static function getNavigationBadge(): ?string
    {
        $count = FailedJob::query()->count();

        return $count > 0 ? (string) $count : null;
    }

    public static function getNavigationBadgeColor(): string
    {
        return 'danger';
    }

    public function getTitle(): string|Htmlable
    {
        return __('ops.failed_jobs.title');
    }

    public function getSubheading(): string|Htmlable|null
    {
        return __('ops.failed_jobs.subheading');
    }

    public function table(Table $table): Table
    {
        return $table
            ->query(FailedJob::query())
            ->defaultSort('failed_at', 'desc')
            ->columns([
                TextColumn::make('job')->label(__('ops.failed_jobs.columns.job'))
                    ->state(fn (FailedJob $record): string => $record->jobName())
                    ->description(fn (FailedJob $record): string => $record->uuid)
                    ->weight('semibold'),
                TextColumn::make('queue')->label(__('ops.failed_jobs.columns.queue'))->badge()->color('gray'),
                TextColumn::make('attempts')->label(__('ops.failed_jobs.columns.attempts'))->alignEnd()
                    ->state(fn (FailedJob $record): int => $record->attempts()),
                TextColumn::make('error')->label(__('ops.failed_jobs.columns.error'))
                    ->state(fn (FailedJob $record): string => $record->errorSummary())
                    ->wrap()->color('danger'),
                TextColumn::make('failed_at')->label(__('ops.failed_jobs.columns.failed_at'))
                    ->since()->dateTimeTooltip()->sortable(),
            ])
            ->filters([
                Filter::make('last_day')->label(__('ops.failed_jobs.filters.last_day'))
                    ->query(fn (Builder $query): Builder => $query->where('failed_at', '>=', now()->subDay())),
            ])
            ->recordActions([
                Action::make('retry')
                    ->label(__('ops.failed_jobs.actions.retry'))
                    ->icon(Heroicon::OutlinedArrowPath)
                    ->requiresConfirmation()
                    ->modalDescription(__('ops.failed_jobs.actions.retry_confirm'))
                    ->action(function (FailedJob $record): void {
                        $this->retry([$record->uuid]);
                        Notification::make()->title(__('ops.failed_jobs.actions.retried'))->success()->send();
                    }),
                Action::make('forget')
                    ->label(__('ops.failed_jobs.actions.forget'))
                    ->icon(Heroicon::OutlinedTrash)
                    ->color('danger')
                    ->requiresConfirmation()
                    ->modalDescription(__('ops.failed_jobs.actions.forget_confirm'))
                    ->action(function (FailedJob $record): void {
                        Artisan::call('queue:forget', ['id' => $record->uuid]);
                        Notification::make()->title(__('ops.failed_jobs.actions.forgotten'))->success()->send();
                    }),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    BulkAction::make('retry_selected')
                        ->label(__('ops.failed_jobs.actions.retry_selected'))
                        ->icon(Heroicon::OutlinedArrowPath)
                        ->requiresConfirmation()
                        ->action(function (Collection $records): void {
                            /** @var Collection<int, FailedJob> $records */
                            $this->retry(array_values($records->map(fn (FailedJob $job): string => $job->uuid)->all()));
                            Notification::make()->title(__('ops.failed_jobs.actions.retried_many', ['count' => $records->count()]))->success()->send();
                        }),
                    BulkAction::make('forget_selected')
                        ->label(__('ops.failed_jobs.actions.forget_selected'))
                        ->icon(Heroicon::OutlinedTrash)
                        ->color('danger')
                        ->requiresConfirmation()
                        ->action(function (Collection $records): void {
                            /** @var Collection<int, FailedJob> $records */
                            foreach ($records as $record) {
                                Artisan::call('queue:forget', ['id' => $record->uuid]);
                            }
                            Notification::make()->title(__('ops.failed_jobs.actions.forgotten_many', ['count' => $records->count()]))->success()->send();
                        }),
                ]),
            ])
            ->poll('30s')
            ->emptyStateHeading(__('ops.failed_jobs.empty'));
    }

    /**
     * @param  list<string>  $uuids
     */
    private function retry(array $uuids): void
    {
        if ($uuids !== []) {
            Artisan::call('queue:retry', ['id' => $uuids]);
        }
    }
}
