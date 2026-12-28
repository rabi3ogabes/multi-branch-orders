<?php

namespace App\Filament\Resources\NotificationLogs;

use App\Domain\Notifications\Enums\DeliveryStatus;
use App\Domain\Notifications\Enums\MessageCategory;
use App\Domain\Notifications\Enums\NotificationChannel;
use App\Domain\Notifications\Models\NotificationLog;
use App\Domain\Notifications\Reports\NotificationLogAccess;
use App\Filament\Navigation\AdminNavigationGroup;
use App\Filament\Resources\NotificationLogs\Pages\ListNotificationLogs;
use App\Filament\Resources\NotificationLogs\Pages\ViewNotificationLog;
use App\Filament\Support\Money;
use App\Models\User;
use BackedEnum;
use Closure;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\DatePicker;
use Filament\Infolists\Components\KeyValueEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use UnitEnum;

/**
 * Every notification decision, read-only: which channel was used, skipped
 * (and why) or failed, for whom, and what it cost. Scoped like the other
 * tenant tables (HQ: company; brand and branch managers: their branches).
 */
class NotificationLogResource extends Resource
{
    protected static string|UnitEnum|null $navigationGroup = AdminNavigationGroup::Settings;

    protected static ?string $model = NotificationLog::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBellAlert;

    protected static ?int $navigationSort = 1;

    public static function getNavigationLabel(): string
    {
        return __('notifications.admin.nav.log');
    }

    public static function getModelLabel(): string
    {
        return __('notifications.admin.log.model');
    }

    public static function getPluralModelLabel(): string
    {
        return __('notifications.admin.log.models');
    }

    public static function canViewAny(): bool
    {
        $user = auth()->user();
        $panel = filament()->getPanel('admin');

        return $user instanceof User && $panel !== null && $user->canAccessPanel($panel);
    }

    public static function canView(Model $record): bool
    {
        return static::canViewAny();
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function canEdit(Model $record): bool
    {
        return false;
    }

    public static function canDelete(Model $record): bool
    {
        return false;
    }

    public static function canDeleteAny(): bool
    {
        return false;
    }

    /**
     * @return Builder<NotificationLog>
     */
    public static function getEloquentQuery(): Builder
    {
        $user = auth()->user();

        return app(NotificationLogAccess::class)->scope(NotificationLog::query(), $user instanceof User ? $user : null);
    }

    public static function channelLabel(?NotificationChannel $channel): string
    {
        return $channel === null ? '' : __('notifications.admin.channel.'.$channel->value);
    }

    public static function statusLabel(?DeliveryStatus $status): string
    {
        return $status === null ? '' : __('notifications.admin.status.'.$status->value);
    }

    public static function categoryLabel(?MessageCategory $category): string
    {
        return __('notifications.admin.category.'.($category->value ?? 'none'));
    }

    /** What the event code (order.accepted, marketing.birthday…) means; the code itself when it has no name. */
    public static function eventLabel(string $event): string
    {
        [$group, $name] = array_pad(explode('.', $event, 2), 2, '');
        $key = match ($group) {
            'order', 'manager' => $event === 'manager.anomaly' ? 'notifications.admin.log.events.anomaly' : 'message_templates.events.'.$event,
            'marketing' => 'marketing.triggers.'.$name,
            'reports' => 'notifications.admin.log.events.report_'.$name,
            default => $event,
        };
        $label = __($key);

        return is_string($label) && $label !== $key ? $label : $event;
    }

    public static function statusColor(?DeliveryStatus $status): string
    {
        return match ($status) {
            DeliveryStatus::Sent, DeliveryStatus::Delivered, DeliveryStatus::Read => 'success',
            DeliveryStatus::Failed => 'danger',
            DeliveryStatus::Queued => 'warning',
            default => 'gray',
        };
    }

    /**
     * @param  array<int, BackedEnum>  $cases
     * @param  callable(mixed): string  $label
     * @return array<string, string>
     */
    private static function options(array $cases, callable $label): array
    {
        return collect($cases)->mapWithKeys(fn (BackedEnum $case) => [(string) $case->value => $label($case)])->all();
    }

    public static function table(Table $table): Table
    {
        $field = fn (string $name): string => __('notifications.admin.log.fields.'.$name);

        return $table
            ->defaultSort('created_at', 'desc')
            ->modifyQueryUsing(fn (Builder $query) => $query->with('user:id,name,phone'))
            ->columns([
                TextColumn::make('created_at')->label($field('created_at'))->dateTime('Y-m-d H:i:s')->sortable(),
                TextColumn::make('event')->label($field('event'))->searchable()
                    ->formatStateUsing(fn (string $state) => static::eventLabel($state))
                    ->tooltip(fn (NotificationLog $record) => $record->event),
                TextColumn::make('channel')->label($field('channel'))->badge()
                    ->formatStateUsing(fn (NotificationChannel $state) => static::channelLabel($state)),
                TextColumn::make('status')->label($field('status'))->badge()
                    ->formatStateUsing(fn (DeliveryStatus $state) => static::statusLabel($state))
                    ->color(fn (DeliveryStatus $state) => static::statusColor($state)),
                TextColumn::make('category')->label($field('category'))
                    ->formatStateUsing(fn (?MessageCategory $state) => static::categoryLabel($state))
                    ->placeholder('—')->toggleable(),
                TextColumn::make('user.name')->label($field('user'))->searchable(),
                TextColumn::make('order_id')->label($field('order'))->placeholder('—')->toggleable(),
                TextColumn::make('reason')->label($field('reason'))->placeholder('—')->wrap()->toggleable(),
                TextColumn::make('cost_minor')->label($field('cost'))->sortable()
                    ->formatStateUsing(fn (NotificationLog $record) => Money::formatIn($record->cost_minor, $record->currency)),
            ])
            ->filters([
                SelectFilter::make('channel')->label($field('channel'))
                    ->options(self::options(NotificationChannel::cases(), fn ($c) => static::channelLabel($c))),
                SelectFilter::make('status')->label($field('status'))
                    ->options(self::options(DeliveryStatus::cases(), fn ($s) => static::statusLabel($s))),
                SelectFilter::make('category')->label($field('category'))
                    ->options(self::options(MessageCategory::cases(), fn ($c) => static::categoryLabel($c))),
                Filter::make('created_at')
                    ->schema([
                        DatePicker::make('from')->label(__('notifications.admin.log.from')),
                        DatePicker::make('until')->label(__('notifications.admin.log.until')),
                    ])
                    ->query(fn (Builder $query, array $data) => $query
                        ->when($data['from'] ?? null, fn (Builder $q, $date) => $q->whereDate('created_at', '>=', $date))
                        ->when($data['until'] ?? null, fn (Builder $q, $date) => $q->whereDate('created_at', '<=', $date))),
            ])
            ->recordActions([ViewAction::make()]);
    }

    public static function infolist(Schema $schema): Schema
    {
        $field = fn (string $name): string => __('notifications.admin.log.fields.'.$name);

        return $schema->components([
            Section::make()->columns(3)->schema([
                TextEntry::make('event')->label($field('event'))
                    ->formatStateUsing(fn (string $state) => static::eventLabel($state))
                    ->tooltip(fn (NotificationLog $record) => $record->event),
                TextEntry::make('channel')->label($field('channel'))->badge()
                    ->formatStateUsing(fn (NotificationChannel $state) => static::channelLabel($state)),
                TextEntry::make('status')->label($field('status'))->badge()
                    ->formatStateUsing(fn (DeliveryStatus $state) => static::statusLabel($state))
                    ->color(fn (DeliveryStatus $state) => static::statusColor($state)),
                TextEntry::make('category')->label($field('category'))
                    ->formatStateUsing(fn (?MessageCategory $state) => static::categoryLabel($state))->placeholder('—'),
                TextEntry::make('user.name')->label($field('user'))->placeholder('—'),
                TextEntry::make('recipient')->label($field('recipient'))->placeholder('—'),
                TextEntry::make('order_id')->label($field('order'))->placeholder('—'),
                TextEntry::make('branch_id')->label($field('branch'))->placeholder('—'),
                TextEntry::make('template')->label($field('template'))->placeholder('—'),
                TextEntry::make('cost_minor')->label($field('cost'))
                    ->formatStateUsing(fn (NotificationLog $record) => Money::formatIn($record->cost_minor, $record->currency)),
                TextEntry::make('reason')->label($field('reason'))->placeholder('—'),
                TextEntry::make('provider_message_id')->label($field('provider_message_id'))->placeholder('—')->copyable(),
                TextEntry::make('created_at')->label($field('created_at'))->dateTime('Y-m-d H:i:s'),
                TextEntry::make('sent_at')->label($field('sent_at'))->dateTime('Y-m-d H:i:s')->placeholder('—'),
                TextEntry::make('delivered_at')->label($field('delivered_at'))->dateTime('Y-m-d H:i:s')->placeholder('—'),
                TextEntry::make('read_at')->label($field('read_at'))->dateTime('Y-m-d H:i:s')->placeholder('—'),
                TextEntry::make('failed_at')->label($field('failed_at'))->dateTime('Y-m-d H:i:s')->placeholder('—'),
            ]),
            Section::make($field('meta'))->collapsed()->schema([
                KeyValueEntry::make('meta')->hiddenLabel()
                    ->state(fn (NotificationLog $record) => collect($record->meta ?? [])
                        ->map(fn (mixed $v) => is_scalar($v) || $v === null ? (string) $v : (string) json_encode($v, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES))
                        ->all()),
            ]),
        ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListNotificationLogs::route('/'),
            'view' => ViewNotificationLog::route('/{record}'),
        ];
    }

    /**
     * Records are only ever addressed by numeric id. Anything else (such as /create, which
     * this read-only resource does not have) is a 404, not a database type error.
     */
    public static function resolveRecordRouteBinding(int|string $key, ?Closure $modifyQuery = null): ?Model
    {
        return ctype_digit((string) $key) ? parent::resolveRecordRouteBinding($key, $modifyQuery) : null;
    }
}
