<?php

namespace App\Filament\Pages;

use App\Domain\Analytics\PrepTime\Models\PrepTimeModel;
use App\Domain\Analytics\PrepTime\PrepModelStatus;
use App\Domain\Analytics\PrepTime\PrepModelTrainer;
use App\Domain\Analytics\PrepTime\PrepSettings;
use App\Domain\Branches\Models\Branch;
use App\Filament\Navigation\AdminNavigationGroup;
use App\Models\User;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Illuminate\Contracts\Support\Htmlable;
use UnitEnum;

/**
 * HQ's read-only view of the v2 prep-time model: per branch, the model in
 * use (v2 version or v1), the latest training run's samples and hold-out
 * error of v1 against v2, when it ran, and a "Retrain now" action. Branches
 * are limited to the HQ admin's company by tenant scoping.
 */
class PrepTimeModels extends Page implements HasTable
{
    protected static string|UnitEnum|null $navigationGroup = AdminNavigationGroup::Insights;

    use InteractsWithTable;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCpuChip;

    protected static ?int $navigationSort = 40;

    protected string $view = 'filament.pages.prep-time-models';

    /** @var array<int, PrepTimeModel>|null latest run per branch, per request */
    private ?array $latest = null;

    public static function canAccess(): bool
    {
        $user = auth()->user();
        $panel = filament()->getPanel('admin');

        return $user instanceof User && $panel !== null && $user->canAccessPanel($panel)
            && $user->isHqAdmin() && $user->company_id !== null;
    }

    public static function getNavigationLabel(): string
    {
        return __('prep_time.nav.label');
    }

    public function getTitle(): string|Htmlable
    {
        return __('prep_time.page.title');
    }

    public function getSubheading(): string|Htmlable|null
    {
        return __('prep_time.page.subheading');
    }

    public function table(Table $table): Table
    {
        $minutes = fn (?float $state): string => $state === null ? '—' : __('prep_time.minutes', ['value' => number_format($state, 1)]);

        return $table
            ->query(Branch::query()->with('brand'))
            ->defaultSort('name_en')
            ->columns([
                TextColumn::make('name_en')->label(__('prep_time.columns.branch'))
                    ->description(fn (Branch $record): string => $record->brand->localized('name'))
                    ->searchable(['name_en', 'name_ar'])->sortable()->weight('semibold'),
                TextColumn::make('model_in_use')->label(__('prep_time.columns.in_use'))->badge()
                    ->state(fn (Branch $record): string => $this->inUse($record))
                    ->color(fn (string $state): string => $state === 'v1' ? 'gray' : 'success'),
                TextColumn::make('last_status')->label(__('prep_time.columns.last_run'))->badge()
                    ->state(fn (Branch $record): ?string => $this->latestFor($record)?->status->label())
                    ->color(fn (Branch $record): string => $this->latestFor($record)?->status->color() ?? 'gray')
                    ->placeholder(__('prep_time.never_trained')),
                TextColumn::make('samples')->label(__('prep_time.columns.samples'))->numeric()->alignEnd()
                    ->state(fn (Branch $record): ?int => $this->latestFor($record)?->samples)->placeholder('—'),
                TextColumn::make('mae_v1')->label(__('prep_time.columns.mae_v1'))->alignEnd()
                    ->state(fn (Branch $record): string => $minutes($this->latestFor($record)?->mae_v1)),
                TextColumn::make('mae_v2')->label(__('prep_time.columns.mae_v2'))->alignEnd()
                    ->state(fn (Branch $record): string => $minutes($this->latestFor($record)?->mae_v2)),
                TextColumn::make('improvement')->label(__('prep_time.columns.improvement'))->alignEnd()
                    ->state(function (Branch $record): string {
                        $gain = $this->latestFor($record)?->improvement();

                        return $gain === null ? '—' : sprintf('%+.1f%%', $gain * 100);
                    })
                    ->color(fn (Branch $record): ?string => ($this->latestFor($record)?->improvement() ?? 0) > 0 ? 'success' : null),
                TextColumn::make('trained_at')->label(__('prep_time.columns.trained_at'))
                    ->state(fn (Branch $record) => $this->latestFor($record)?->trained_at)
                    ->since()->placeholder('—'),
            ])
            ->recordActions([
                Action::make('retrain')
                    ->label(__('prep_time.actions.retrain'))
                    ->icon(Heroicon::OutlinedArrowPath)
                    ->requiresConfirmation()
                    ->modalDescription(__('prep_time.actions.retrain_confirm'))
                    ->action(function (Branch $record, PrepModelTrainer $trainer): void {
                        $model = $trainer->train($record);
                        $this->latest = null;

                        Notification::make()
                            ->title(__('prep_time.actions.retrained', ['branch' => $record->localized('name')]))
                            ->body($model->status->label())
                            ->color($model->status->color())
                            ->status($model->status === PrepModelStatus::Activated ? 'success' : 'info')
                            ->send();
                    }),
            ])
            ->emptyStateHeading(__('prep_time.empty'));
    }

    private function inUse(Branch $branch): string
    {
        if (! app(PrepSettings::class)->enabled($branch)) {
            return 'v1';
        }
        $latest = $this->latestFor($branch);

        return $latest !== null && $latest->active ? $latest->label() : 'v1';
    }

    private function latestFor(Branch $branch): ?PrepTimeModel
    {
        if ($this->latest === null) {
            $ids = Branch::query()->pluck('id');
            $this->latest = PrepTimeModel::query()
                ->whereIn('id', PrepTimeModel::query()->selectRaw('MAX(id)')->whereIn('branch_id', $ids)->groupBy('branch_id'))
                ->get()
                ->keyBy('branch_id')
                ->all();
        }

        return $this->latest[$branch->id] ?? null;
    }
}
