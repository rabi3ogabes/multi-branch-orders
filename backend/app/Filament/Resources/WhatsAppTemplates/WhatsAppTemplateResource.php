<?php

namespace App\Filament\Resources\WhatsAppTemplates;

use App\Domain\Notifications\WhatsApp\Models\WhatsAppTemplate;
use App\Filament\Navigation\AdminNavigationGroup;
use App\Filament\Resources\WhatsAppTemplates\Pages\ListWhatsAppTemplates;
use App\Filament\Resources\WhatsAppTemplates\Pages\ViewWhatsAppTemplate;
use App\Models\User;
use BackedEnum;
use Closure;
use Filament\Actions\ViewAction;
use Filament\Infolists\Components\IconEntry;
use Filament\Infolists\Components\RepeatableEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ToggleColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use UnitEnum;

/**
 * The WhatsApp template manager: every template of the business account as Meta has it
 * (synced daily and on demand). Read-only; HQ may only switch a template off for the
 * platform. HQ admins only.
 */
class WhatsAppTemplateResource extends Resource
{
    protected static string|UnitEnum|null $navigationGroup = AdminNavigationGroup::Settings;

    protected static ?string $model = WhatsAppTemplate::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedChatBubbleLeftRight;

    protected static ?int $navigationSort = 20;

    protected static ?string $recordTitleAttribute = 'name';

    public static function getNavigationLabel(): string
    {
        return __('whatsapp_admin.nav.templates');
    }

    public static function getModelLabel(): string
    {
        return __('whatsapp_admin.templates.model');
    }

    public static function getPluralModelLabel(): string
    {
        return __('whatsapp_admin.templates.models');
    }

    public static function canViewAny(): bool
    {
        $user = auth()->user();

        return $user instanceof User && $user->isHqAdmin();
    }

    public static function canView(Model $record): bool
    {
        return static::canViewAny();
    }

    /** Only the `enabled` switch; everything else belongs to Meta. */
    public static function canEdit(Model $record): bool
    {
        return static::canViewAny();
    }

    public static function canCreate(): bool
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

    public static function categoryLabel(string $category): string
    {
        $key = 'whatsapp_admin.templates.category.'.$category;

        return __($key) === $key ? ucfirst(strtolower($category)) : __($key);
    }

    public static function statusLabel(string $status): string
    {
        $key = 'whatsapp_admin.templates.status.'.$status;

        return __($key) === $key ? ucfirst(strtolower(str_replace('_', ' ', $status))) : __($key);
    }

    public static function statusColor(string $status): string
    {
        return match ($status) {
            'APPROVED' => 'success',
            'PENDING', 'IN_APPEAL' => 'warning',
            'REJECTED', 'DISABLED', 'DELETED' => 'danger',
            default => 'gray',
        };
    }

    public static function categoryColor(string $category): string
    {
        return match ($category) {
            'UTILITY' => 'info',
            'MARKETING' => 'primary',
            default => 'gray',
        };
    }

    /**
     * @param  list<string>  $values
     * @param  callable(string): string  $label
     * @return array<string, string>
     */
    private static function options(array $values, callable $label): array
    {
        return collect($values)->mapWithKeys(fn (string $value) => [$value => $label($value)])->all();
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('name')
            ->emptyStateHeading(__('whatsapp_admin.templates.empty'))
            ->columns([
                TextColumn::make('name')->label(__('whatsapp_admin.templates.fields.name'))
                    ->searchable()->sortable()->weight('semibold')->fontFamily('mono'),
                TextColumn::make('language')->label(__('whatsapp_admin.templates.fields.language'))
                    ->badge()->color('gray')->sortable(),
                TextColumn::make('category')->label(__('whatsapp_admin.templates.fields.category'))->badge()
                    ->formatStateUsing(fn (string $state) => static::categoryLabel($state))
                    ->color(fn (string $state) => static::categoryColor($state)),
                TextColumn::make('status')->label(__('whatsapp_admin.templates.fields.status'))->badge()
                    ->formatStateUsing(fn (string $state) => static::statusLabel($state))
                    ->color(fn (string $state) => static::statusColor($state)),
                TextColumn::make('body_param_count')->label(__('whatsapp_admin.templates.fields.body_params'))
                    ->numeric()->alignCenter(),
                ToggleColumn::make('enabled')->label(__('whatsapp_admin.templates.fields.enabled')),
                TextColumn::make('synced_at')->label(__('whatsapp_admin.templates.fields.synced_at'))
                    ->since()->sortable()->placeholder(__('whatsapp_admin.templates.fields.never')),
            ])
            ->filters([
                SelectFilter::make('status')->label(__('whatsapp_admin.templates.fields.status'))
                    ->options(self::options(['APPROVED', 'PENDING', 'IN_APPEAL', 'REJECTED', 'PAUSED', 'DISABLED', 'LIMIT_EXCEEDED', 'DELETED'], static::statusLabel(...))),
                SelectFilter::make('category')->label(__('whatsapp_admin.templates.fields.category'))
                    ->options(self::options(['UTILITY', 'MARKETING', 'AUTHENTICATION'], static::categoryLabel(...))),
                SelectFilter::make('language')->label(__('whatsapp_admin.templates.fields.language'))
                    ->options(fn () => WhatsAppTemplate::query()->distinct()->orderBy('language')->pluck('language', 'language')->all()),
                TernaryFilter::make('enabled')->label(__('whatsapp_admin.templates.fields.enabled')),
            ])
            ->recordActions([ViewAction::make()]);
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema->components([
            Section::make(__('whatsapp_admin.templates.sections.template'))->columns(3)->schema([
                TextEntry::make('name')->label(__('whatsapp_admin.templates.fields.name'))->fontFamily('mono')->copyable(),
                TextEntry::make('language')->label(__('whatsapp_admin.templates.fields.language'))->badge()->color('gray'),
                TextEntry::make('meta_id')->label(__('whatsapp_admin.templates.fields.meta_id'))->placeholder('—')->copyable(),
                TextEntry::make('category')->label(__('whatsapp_admin.templates.fields.category'))->badge()
                    ->formatStateUsing(fn (string $state) => static::categoryLabel($state))
                    ->color(fn (string $state) => static::categoryColor($state)),
                TextEntry::make('status')->label(__('whatsapp_admin.templates.fields.status'))->badge()
                    ->formatStateUsing(fn (string $state) => static::statusLabel($state))
                    ->color(fn (string $state) => static::statusColor($state)),
                IconEntry::make('enabled')->label(__('whatsapp_admin.templates.fields.enabled'))->boolean(),
                TextEntry::make('body_param_count')->label(__('whatsapp_admin.templates.fields.body_params')),
                TextEntry::make('synced_at')->label(__('whatsapp_admin.templates.fields.synced_at'))
                    ->since()->placeholder(__('whatsapp_admin.templates.fields.never')),
            ]),
            Section::make(__('whatsapp_admin.templates.sections.components'))->schema([
                RepeatableEntry::make('components')->hiddenLabel()->columns(3)->schema([
                    TextEntry::make('type')->label(__('whatsapp_admin.templates.fields.type'))->badge()->color('gray'),
                    TextEntry::make('format')->label(__('whatsapp_admin.templates.fields.format'))->placeholder('—'),
                    TextEntry::make('buttons')->label(__('whatsapp_admin.templates.fields.buttons'))
                        ->placeholder('—')
                        ->listWithLineBreaks()
                        ->formatStateUsing(fn (mixed $state) => is_array($state)
                            ? trim(($state['text'] ?? '').' · '.strtolower((string) ($state['type'] ?? '')), ' ·')
                            : (string) $state),
                    TextEntry::make('text')->label(__('whatsapp_admin.templates.fields.text'))
                        ->placeholder('—')->columnSpanFull()->prose(),
                ]),
            ]),
        ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListWhatsAppTemplates::route('/'),
            'view' => ViewWhatsAppTemplate::route('/{record}'),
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
