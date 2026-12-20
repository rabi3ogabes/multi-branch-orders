<?php

namespace App\Filament\Resources\AccessRequests;

use App\Domain\Access\AccessRequests;
use App\Domain\Access\Capabilities;
use App\Domain\Access\Enums\RequestStatus;
use App\Domain\Access\Enums\RequestType;
use App\Domain\Access\Models\AccessRequest;
use App\Domain\Identity\Enums\Role;
use App\Filament\Navigation\AdminNavigationGroup;
use App\Filament\Resources\AccessRequests\Pages\ListAccessRequests;
use App\Models\User;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

/**
 * Requests to HQ. HQ sees its company's and answers them; brand and branch
 * managers see their own, with HQ's answer, and may withdraw a pending one.
 * New requests start on "My access".
 */
class AccessRequestResource extends Resource
{
    protected static ?string $model = AccessRequest::class;

    protected static string|UnitEnum|null $navigationGroup = AdminNavigationGroup::Settings;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedInboxArrowDown;

    protected static ?int $navigationSort = -9;

    public static function user(): ?User
    {
        $user = auth()->user();

        return $user instanceof User ? $user : null;
    }

    public static function isHq(): bool
    {
        return self::user()?->hasRole(Role::HqAdmin->value) ?? false;
    }

    public static function getNavigationLabel(): string
    {
        return __(self::isHq() ? 'admin_access.requests.nav_hq' : 'admin_access.requests.nav');
    }

    public static function getModelLabel(): string
    {
        return __('admin_access.requests.model');
    }

    public static function getPluralModelLabel(): string
    {
        return self::getNavigationLabel();
    }

    public static function getNavigationBadge(): ?string
    {
        $count = AccessRequests::pendingCount(self::user());

        return $count > 0 ? (string) $count : null;
    }

    public static function getNavigationBadgeColor(): string
    {
        return 'warning';
    }

    public static function getNavigationBadgeTooltip(): ?string
    {
        return __('admin_access.requests.pending_badge');
    }

    public static function canViewAny(): bool
    {
        return self::user()?->hasAnyRole(Role::panelRoles()) ?? false;
    }

    public static function canCreate(): bool
    {
        return false;
    }

    /** @return Builder<AccessRequest> */
    public static function getEloquentQuery(): Builder
    {
        return AccessRequests::visibleTo(self::user())->with(['requester', 'brand', 'branch', 'decider']);
    }

    public static function table(Table $table): Table
    {
        $hq = self::isHq();

        return $table
            ->defaultSort(fn (Builder $query) => $query
                ->orderByRaw("case when status = 'pending' then 0 else 1 end")
                ->orderByDesc('created_at'))
            ->columns([
                // On narrower screens the time sits under the sender and the
                // type and answer under the request and its status, so the
                // request and HQ's buttons always fit.
                TextColumn::make('created_at')
                    ->label(__('admin_access.requests.columns.when'))
                    ->since()
                    ->dateTimeTooltip()
                    ->sortable()
                    ->visibleFrom($hq ? 'xl' : 'sm'),
                TextColumn::make('requester.name')
                    ->label(__('admin_access.requests.columns.from'))
                    ->description(fn (AccessRequest $record): string => collect([$record->scopeLabel(), $record->created_at->diffForHumans()])->filter()->implode(' · '))
                    ->wrap()
                    ->extraAttributes(['style' => 'min-width: 11rem; max-width: 14rem'])
                    ->visible($hq)
                    ->searchable(),
                TextColumn::make('subject')
                    ->label(__('admin_access.requests.columns.request'))
                    ->weight('medium')
                    ->wrap()
                    ->extraAttributes(['style' => 'min-width: 15rem'])
                    ->description(fn (AccessRequest $record): ?string => $record->message === null ? null : str($record->message)->limit(140)->toString())
                    ->searchable(),
                TextColumn::make('type')
                    ->label(__('admin_access.requests.columns.type'))
                    ->badge()
                    ->color('gray')
                    ->formatStateUsing(fn (RequestType $state): string => $state->label())
                    ->visibleFrom('xl'),
                TextColumn::make('status')
                    ->label(__('admin_access.requests.columns.status'))
                    ->badge()
                    ->formatStateUsing(fn (RequestStatus $state): string => $state->label())
                    ->color(fn (RequestStatus $state): string => $state->color())
                    ->description(fn (AccessRequest $record): ?string => self::answer($record))
                    ->extraAttributes(['style' => 'min-width: 11rem; max-width: 18rem'])
                    ->wrap(),
            ])
            ->filters([
                SelectFilter::make('status')
                    ->label(__('admin_access.requests.columns.status'))
                    ->options(collect(RequestStatus::cases())->mapWithKeys(fn (RequestStatus $s): array => [$s->value => $s->label()])->all()),
                SelectFilter::make('type')
                    ->label(__('admin_access.requests.columns.type'))
                    ->options(collect(RequestType::cases())->mapWithKeys(fn (RequestType $t): array => [$t->value => $t->label()])->all()),
            ])
            ->recordActions([
                self::approveAction(),
                self::declineAction(),
                Action::make('withdraw')
                    ->label(__('admin_access.requests.withdraw'))
                    // An icon with its name on hover below wide screens, so the row fits.
                    ->button()
                    ->outlined()
                    ->size('sm')
                    ->labeledFrom('xl')
                    ->tooltip(__('admin_access.requests.withdraw'))
                    ->icon(Heroicon::OutlinedArrowUturnLeft)
                    ->color('gray')
                    ->requiresConfirmation()
                    ->modalHeading(__('admin_access.requests.withdraw_heading'))
                    ->visible(fn (AccessRequest $record): bool => AccessRequests::canWithdraw(self::user(), $record))
                    ->action(function (AccessRequest $record): void {
                        $user = self::user();
                        if ($user !== null) {
                            app(AccessRequests::class)->withdraw($user, $record);
                        }
                    }),
            ])
            ->emptyStateIcon(Heroicon::OutlinedInboxArrowDown)
            ->emptyStateHeading(__($hq ? 'admin_access.requests.empty_hq' : 'admin_access.requests.empty'))
            ->emptyStateDescription(__($hq ? 'admin_access.requests.empty_hq_hint' : 'admin_access.requests.empty_hint'));
    }

    public static function approveAction(): Action
    {
        return Action::make('approve')
            ->label(__('admin_access.requests.approve'))
            ->button()
            ->outlined()
            ->size('sm')
            ->labeledFrom('xl')
            ->tooltip(__('admin_access.requests.approve'))
            ->modalSubmitActionLabel(__('admin_access.requests.approve'))
            ->icon(Heroicon::OutlinedCheckCircle)
            ->color('success')
            ->modalHeading(fn (AccessRequest $record): string => __('admin_access.requests.approve_heading', ['subject' => $record->subject]))
            ->modalDescription(fn (AccessRequest $record): string => self::approveHint($record))
            ->modalContent(fn (AccessRequest $record): ?View => $record->type === RequestType::BranchLook
                ? view('filament.access.look-preview', ['request' => $record])
                : null)
            ->schema([
                Textarea::make('note')->label(__('admin_access.requests.note'))->rows(3)->maxLength(1000),
            ])
            ->visible(fn (AccessRequest $record): bool => AccessRequests::canDecide(self::user(), $record))
            ->action(function (AccessRequest $record, array $data): void {
                $user = self::user();
                if ($user !== null) {
                    app(AccessRequests::class)->approve($user, $record, $data['note'] ?? null);
                }
            });
    }

    public static function declineAction(): Action
    {
        return Action::make('decline')
            ->label(__('admin_access.requests.decline'))
            ->button()
            ->outlined()
            ->size('sm')
            ->labeledFrom('xl')
            ->tooltip(__('admin_access.requests.decline'))
            ->modalSubmitActionLabel(__('admin_access.requests.decline'))
            ->icon(Heroicon::OutlinedXCircle)
            ->color('danger')
            ->modalHeading(fn (AccessRequest $record): string => __('admin_access.requests.decline_heading', ['subject' => $record->subject]))
            ->schema([
                Textarea::make('note')->label(__('admin_access.requests.decline_note'))->rows(3)->required()->maxLength(1000),
            ])
            ->visible(fn (AccessRequest $record): bool => AccessRequests::canDecide(self::user(), $record))
            ->action(function (AccessRequest $record, array $data): void {
                $user = self::user();
                if ($user !== null) {
                    app(AccessRequests::class)->decline($user, $record, $data['note'] ?? null);
                }
            });
    }

    /** "Noora, 2 hours ago": who answered, and when. */
    /** HQ's note, if any, and who answered when: shown under the status. */
    private static function answer(AccessRequest $record): ?string
    {
        $note = $record->decision_note === null ? null : str($record->decision_note)->limit(120)->toString();

        return collect([$note, self::answeredBy($record)])->filter()->implode(' — ') ?: null;
    }

    private static function answeredBy(AccessRequest $record): ?string
    {
        $decider = $record->decider;
        if ($decider === null) {
            return null;
        }

        return trans('admin_access.requests.answered_by', [
            'name' => $decider->name,
            'when' => $record->decided_at?->diffForHumans() ?? '',
        ]);
    }

    /** What approving does, so HQ knows what is left to them. */
    private static function approveHint(AccessRequest $record): string
    {
        if ($record->type === RequestType::BranchLook) {
            return __('admin_access.requests.approve_look_hint');
        }
        if ($record->type === RequestType::OwnMenu) {
            return __('admin_access.requests.approve_menu_hint');
        }
        if ($record->type === RequestType::Access && $record->capability !== null) {
            $area = Capabilities::find($record->capability)?->label() ?? $record->capability;

            return __('admin_access.requests.approve_access_hint', ['area' => $area, 'name' => $record->requester->name]);
        }

        return __('admin_access.requests.approve_hint');
    }

    public static function getPages(): array
    {
        return [
            'index' => ListAccessRequests::route('/'),
        ];
    }
}
