<?php

namespace App\Filament\Resources\MessageTemplates;

use App\Domain\Notifications\Templates\MessageEvents;
use App\Domain\Notifications\Templates\Models\MessageTemplate;
use App\Filament\Navigation\AdminNavigationGroup;
use App\Filament\Resources\MessageTemplates\Pages\CreateMessageTemplate;
use App\Filament\Resources\MessageTemplates\Pages\EditMessageTemplate;
use App\Filament\Resources\MessageTemplates\Pages\ListMessageTemplates;
use App\Models\User;
use BackedEnum;
use Closure;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Html;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Tabs;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ToggleColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\HtmlString;
use UnitEnum;

/**
 * Message templates: HQ's own wording for the order updates and manager
 * alerts, in English and Arabic, sent the same on push, e-mail, WhatsApp
 * and SMS. Deleting one goes back to Sufra's wording. HQ admins only.
 */
class MessageTemplateResource extends Resource
{
    /** Every line a message can have, in form order. */
    private const LINES = ['title', 'body', 'body_delivery', 'body_pickup', 'body_drive_thru'];

    protected static string|UnitEnum|null $navigationGroup = AdminNavigationGroup::Settings;

    protected static ?string $model = MessageTemplate::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedChatBubbleBottomCenterText;

    protected static ?int $navigationSort = 16;

    public static function getNavigationLabel(): string
    {
        return __('message_templates.nav');
    }

    public static function getModelLabel(): string
    {
        return __('message_templates.model');
    }

    public static function getPluralModelLabel(): string
    {
        return __('message_templates.models');
    }

    public static function canViewAny(): bool
    {
        $user = auth()->user();

        return $user instanceof User && $user->isHqAdmin();
    }

    public static function canCreate(): bool
    {
        return static::canViewAny();
    }

    public static function canEdit(Model $record): bool
    {
        return static::canViewAny();
    }

    public static function canDelete(Model $record): bool
    {
        return static::canViewAny();
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make(__('message_templates.sections.message'))->columns(2)->schema([
                Select::make('event')->label(__('message_templates.fields.event'))
                    ->options(fn (?MessageTemplate $record) => self::eventOptions($record))
                    ->required()->live()->native(false)
                    ->disabledOn('edit')
                    ->helperText(__('message_templates.fields.event_help'))
                    ->afterStateUpdated(function (?string $state, Set $set): void {
                        $event = MessageEvents::find($state);
                        foreach (['en', 'ar'] as $locale) {
                            foreach (self::LINES as $line) {
                                $set("lines.{$locale}.{$line}", $event !== null && isset($event->lines[$line]) ? $event->defaultLine($line, $locale) : null);
                            }
                        }
                    }),
                Toggle::make('is_active')->label(__('message_templates.fields.active'))
                    ->helperText(__('message_templates.fields.active_help'))
                    ->default(true)->inline(false),
            ]),
            Tabs::make(__('message_templates.sections.wording'))
                ->visible(fn (Get $get) => MessageEvents::find($get('event')) !== null)
                ->columnSpanFull()
                ->tabs([self::localeTab('en', 'English'), self::localeTab('ar', 'العربية')]),
        ]);
    }

    private static function localeTab(string $locale, string $label): Tab
    {
        $fields = [];
        foreach (self::LINES as $line) {
            $fields[] = self::lineField($locale, $line);
        }
        $fields[] = Html::make(fn (Get $get) => self::preview($get, $locale));

        return Tab::make($label)->schema($fields);
    }

    private static function lineField(string $locale, string $line): Component
    {
        $path = "lines.{$locale}.{$line}";
        $field = $line === 'title'
            ? TextInput::make($path)->maxLength(120)
            : Textarea::make($path)->rows(3)->maxLength(600);

        return $field
            ->label(__('message_templates.lines.'.$line))
            ->live(onBlur: true)
            ->visible(fn (Get $get) => isset(MessageEvents::find($get('event'))->lines[$line]))
            ->placeholder(fn (Get $get) => MessageEvents::find($get('event'))?->defaultLine($line, $locale))
            ->helperText(fn (Get $get) => __('message_templates.fields.placeholders', [
                'list' => '{'.implode('} {', MessageEvents::find($get('event'))->placeholders ?? []).'}',
            ]))
            ->extraInputAttributes($locale === 'ar' ? ['dir' => 'rtl'] : [])
            ->rule(fn (Get $get) => function (string $attribute, mixed $value, Closure $fail) use ($get): void {
                $event = MessageEvents::find($get('event'));
                if ($event === null || ! is_string($value)) {
                    return;
                }
                $unknown = array_diff(MessageEvents::placeholdersIn($value), $event->placeholders);
                if ($unknown !== []) {
                    $fail(__('message_templates.unknown_placeholder', ['list' => '{'.implode('} {', $unknown).'}']));
                }
            });
    }

    /** A phone-style card with the sample values filled in. */
    private static function preview(Get $get, string $locale): HtmlString
    {
        $event = MessageEvents::find($get('event'));
        if ($event === null) {
            return new HtmlString('');
        }
        $text = function (string $line) use ($get, $event, $locale): string {
            if (! isset($event->lines[$line])) {
                return '';
            }
            $value = $get("lines.{$locale}.{$line}");
            $value = is_string($value) && trim($value) !== '' ? $value : $event->defaultLine($line, $locale);

            return strtr($value, self::samples($locale));
        };
        $body = $text('body') !== '' ? $text('body') : $text('body_delivery');
        $dir = $locale === 'ar' ? 'rtl' : 'ltr';

        return new HtmlString(
            '<div dir="'.$dir.'" style="max-width:24rem;border-radius:1.1rem;padding:.8rem 1rem;background:rgb(250 250 249);border:1px solid rgb(0 0 0 / .08);box-shadow:0 8px 24px -12px rgb(0 0 0 / .25)">'
            .'<div style="font-size:.7rem;letter-spacing:.04em;text-transform:uppercase;color:rgb(120 113 108)">'.e(__('message_templates.preview', [], $locale)).'</div>'
            .'<div style="font-weight:700;font-size:.95rem;margin-top:.25rem;color:rgb(28 25 23)">'.e($text('title')).'</div>'
            .'<div style="font-size:.875rem;line-height:1.4;margin-top:.15rem;color:rgb(68 64 60)">'.nl2br(e($body)).'</div>'
            .'</div>'
        );
    }

    /** @return array<string, string> {placeholder} => an example value */
    public static function samples(string $locale): array
    {
        $values = $locale === 'ar'
            ? ['code' => 'K7Q4MZ', 'brand' => 'برجر هاوس', 'branch' => 'اللؤلؤة', 'time' => '19:45', 'minutes' => '12', 'stars' => '2', 'comment' => 'وصل الطلب باردًا', 'date' => '2026-12-20', 'orders' => '48', 'revenue' => '3,240.00 ر.ق', 'cancelled' => '2']
            : ['code' => 'K7Q4MZ', 'brand' => 'Burger House', 'branch' => 'The Pearl', 'time' => '19:45', 'minutes' => '12', 'stars' => '2', 'comment' => 'The food arrived cold', 'date' => '2026-12-20', 'orders' => '48', 'revenue' => 'QAR 3,240.00', 'cancelled' => '2'];

        $samples = [];
        foreach ($values as $name => $value) {
            $samples['{'.$name.'}'] = $value;
        }

        return $samples;
    }

    /** @return array<string, array<string, string>> messages not reworded yet (and the one being edited) */
    private static function eventOptions(?MessageTemplate $record): array
    {
        $taken = MessageTemplate::query()->pluck('event')->all();
        $options = [];
        foreach (MessageEvents::options() as $audience => $events) {
            foreach ($events as $key => $label) {
                if ($record?->event === $key || ! in_array($key, $taken, true)) {
                    $options[$audience][$key] = $label;
                }
            }
        }

        return $options;
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('event')
            ->emptyStateHeading(__('message_templates.empty.heading'))
            ->emptyStateDescription(__('message_templates.empty.description'))
            ->emptyStateIcon(Heroicon::OutlinedChatBubbleBottomCenterText)
            ->columns([
                TextColumn::make('event')->label(__('message_templates.fields.event'))->weight('semibold')
                    ->formatStateUsing(fn (string $state) => MessageEvents::find($state)?->label() ?? $state)
                    ->description(fn (MessageTemplate $record) => self::excerpt($record)),
                TextColumn::make('audience')->label(__('message_templates.fields.audience'))->badge()->color('gray')
                    ->state(fn (MessageTemplate $record) => $record->messageEvent()?->audienceLabel()),
                ToggleColumn::make('is_active')->label(__('message_templates.fields.active')),
                TextColumn::make('updated_at')->label(__('message_templates.fields.updated_at'))->since()->visibleFrom('lg'),
            ])
            ->recordActions([
                EditAction::make(),
                DeleteAction::make()
                    ->label(__('message_templates.restore'))
                    ->icon(Heroicon::OutlinedArrowUturnLeft)
                    ->modalHeading(__('message_templates.restore_heading'))
                    ->modalDescription(__('message_templates.restore_help')),
            ]);
    }

    /** The title in the admin's language, as HQ wrote it. */
    private static function excerpt(MessageTemplate $record): string
    {
        $locale = app()->getLocale() === 'ar' ? 'ar' : 'en';
        $title = $record->lines[$locale]['title'] ?? null;

        return is_string($title) && $title !== '' ? $title : (string) $record->messageEvent()?->defaultLine('title', $locale);
    }

    /**
     * The form with every line filled in: HQ's wording, or Sufra's where HQ
     * kept it, so the admin edits the text rather than retyping it.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public static function withDefaults(array $data): array
    {
        $event = MessageEvents::find(is_string($data['event'] ?? null) ? $data['event'] : null);
        if ($event === null) {
            return $data;
        }
        foreach (['en', 'ar'] as $locale) {
            foreach (array_keys($event->lines) as $line) {
                $text = $data['lines'][$locale][$line] ?? null;
                if (! is_string($text) || trim($text) === '') {
                    $data['lines'][$locale][$line] = $event->defaultLine($line, $locale);
                }
            }
        }

        return $data;
    }

    /**
     * Only the lines HQ changed are kept: the rest follow Sufra's wording,
     * including later improvements to it.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public static function onlyChanges(array $data): array
    {
        $event = MessageEvents::find(is_string($data['event'] ?? null) ? $data['event'] : null);
        $lines = [];
        foreach (['en', 'ar'] as $locale) {
            $lines[$locale] = [];
            foreach (array_keys($event->lines ?? []) as $line) {
                $text = $data['lines'][$locale][$line] ?? null;
                $text = is_string($text) ? trim($text) : '';
                if ($text !== '' && $text !== $event?->defaultLine($line, $locale)) {
                    $lines[$locale][$line] = $text;
                }
            }
        }
        $data['lines'] = $lines;

        return $data;
    }

    public static function getPages(): array
    {
        return [
            'index' => ListMessageTemplates::route('/'),
            'create' => CreateMessageTemplate::route('/create'),
            'edit' => EditMessageTemplate::route('/{record}/edit'),
        ];
    }
}
