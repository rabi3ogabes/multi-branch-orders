<?php

namespace App\Filament\Resources\Integrations;

use App\Domain\Integrations\Drivers\FirebaseDriver;
use App\Domain\Integrations\Drivers\IntegrationDriver;
use App\Domain\Integrations\Field;
use App\Domain\Integrations\FirebaseFiles;
use App\Domain\Integrations\IntegrationChannel;
use App\Domain\Integrations\IntegrationDrivers;
use App\Domain\Integrations\Integrations;
use App\Domain\Integrations\Models\Integration;
use App\Domain\Integrations\SignInCodes;
use App\Domain\Maps\MapTiles;
use App\Filament\Navigation\AdminNavigationGroup;
use App\Filament\Resources\Integrations\Pages\CreateIntegration;
use App\Filament\Resources\Integrations\Pages\EditIntegration;
use App\Filament\Resources\Integrations\Pages\ListIntegrations;
use App\Models\User;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Group;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Support\Enums\Width;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ToggleColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use UnitEnum;

/**
 * Integrations: the e-mail, push, SMS, WhatsApp and maps providers. HQ adds
 * them, switches one on per channel and checks it works. Secrets are stored
 * encrypted and never sent back to the browser. HQ admins only.
 */
class IntegrationResource extends Resource
{
    protected static string|UnitEnum|null $navigationGroup = AdminNavigationGroup::Settings;

    protected static ?string $model = Integration::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedPuzzlePiece;

    protected static ?int $navigationSort = 15;

    protected static ?string $recordTitleAttribute = 'name';

    public static function getNavigationLabel(): string
    {
        return __('integrations.nav');
    }

    public static function getModelLabel(): string
    {
        return __('integrations.model');
    }

    public static function getPluralModelLabel(): string
    {
        return __('integrations.models');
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
            Section::make(__('integrations.sections.provider'))->columns(2)->schema([
                Select::make('channel')->label(__('integrations.fields.channel'))
                    ->options(IntegrationChannel::options())
                    ->required()->live()
                    ->disabledOn('edit')
                    ->afterStateUpdated(function (?string $state, Set $set): void {
                        $options = IntegrationDrivers::options(IntegrationChannel::tryFrom((string) $state));
                        $set('driver', array_key_first($options));
                    }),
                Select::make('driver')->label(__('integrations.fields.driver'))
                    ->options(function (Get $get): array {
                        $channel = IntegrationChannel::tryFrom((string) $get('channel'));

                        return $channel === null ? [] : IntegrationDrivers::options($channel);
                    })
                    ->required()->live()
                    ->disabled(fn (Get $get, string $operation) => $operation === 'edit' || IntegrationChannel::tryFrom((string) $get('channel')) === null),
                TextInput::make('name')->label(__('integrations.fields.name'))
                    ->required()->maxLength(80)
                    ->helperText(__('integrations.fields.name_help')),
                Toggle::make('is_active')->label(__('integrations.fields.active'))
                    ->helperText(__('integrations.fields.active_help'))
                    ->inline(false),
            ]),
            Section::make(__('integrations.sections.settings'))
                ->description(__('integrations.sections.settings_help'))
                ->visible(fn (Get $get) => IntegrationDrivers::find($get('driver')) !== null)
                ->schema(array_map(self::driverGroup(...), IntegrationDrivers::all())),
        ]);
    }

    private static function driverGroup(IntegrationDriver $driver): Group
    {
        return Group::make()
            ->statePath('settings')
            ->columns(2)
            ->visible(fn (Get $get) => $get('driver') === $driver->key())
            ->schema([
                ...($driver instanceof FirebaseDriver ? [self::firebaseFiles()] : []),
                ...array_map(fn (Field $field) => self::input($driver, $field), $driver->fields()),
            ]);
    }

    /**
     * Drop Firebase's files here (service account, google-services.json, the
     * web config, the Apple plist): each is read and fills the fields below.
     * The files themselves are not kept.
     */
    private static function firebaseFiles(): FileUpload
    {
        return FileUpload::make('firebase_files')
            ->label(__('integrations.upload.label'))
            ->helperText(__('integrations.upload.help'))
            ->multiple()
            ->storeFiles(false)
            ->dehydrated(false)
            ->maxSize(512)
            ->columnSpanFull()
            ->live()
            ->afterStateUpdated(function (mixed $state, Set $set): void {
                if (! is_array($state) || $state === []) {
                    return;
                }
                $filled = [];
                $notes = [];
                foreach ($state as $file) {
                    if (! $file instanceof TemporaryUploadedFile) {
                        continue;
                    }
                    $read = FirebaseFiles::read((string) $file->get());
                    foreach ($read['values'] as $key => $value) {
                        $set($key, $value);
                    }
                    $notes[] = match (true) {
                        $read['kind'] === null => self::text('integrations.upload.unknown', ['file' => $file->getClientOriginalName()]),
                        $read['kind'] === FirebaseFiles::APPLE => self::text('integrations.upload.apple'),
                        $read['values'] === [] => self::text('integrations.upload.no_match', ['kind' => self::text('integrations.upload.kinds.'.$read['kind']) ?? $read['kind']]),
                        default => null,
                    };
                    $filled = [...$filled, ...array_keys($read['values'])];
                }
                $set('firebase_files', []);

                $labels = array_map(fn (string $key) => self::text('integrations.fields.fcm.'.$key) ?? $key, array_values(array_unique($filled)));
                $body = implode(' ', array_filter([
                    $labels === [] ? null : self::text('integrations.upload.filled', ['fields' => implode(app()->getLocale() === 'ar' ? '، ' : ', ', $labels)]),
                    ...$notes,
                ]));
                Notification::make()
                    ->title($labels === [] ? __('integrations.upload.nothing') : __('integrations.upload.done'))
                    ->body($body)
                    ->status($labels === [] ? 'warning' : 'success')
                    ->send();
            });
    }

    private static function input(IntegrationDriver $driver, Field $field): Component
    {
        $label = self::text("integrations.fields.{$driver->key()}.{$field->key}") ?? $field->key;
        $help = $field->help ? self::text("integrations.help.{$driver->key()}.{$field->key}", ['url' => url('/webhooks/whatsapp'), 'site' => MapTiles::referer()]) : null;

        if ($field->type === Field::SELECT) {
            return Select::make($field->key)->label($label)->helperText($help)
                ->options(collect($field->options)->mapWithKeys(fn (string $value) => [$value => self::text("integrations.options.{$value}") ?? $value])->all())
                ->default($field->default)
                ->required($field->required)->native(false);
        }

        if ($field->type === Field::SECRET_BLOCK) {
            return Textarea::make($field->key)->label($label)
                ->helperText(fn (string $operation) => self::secretHelp($help, $operation))
                ->rows(6)->columnSpanFull()
                ->extraInputAttributes(['spellcheck' => 'false', 'autocomplete' => 'off', 'dir' => 'ltr', 'class' => 'font-mono text-xs'])
                ->required(fn (string $operation) => $field->required && $operation === 'create')
                ->rule(fn () => function (string $attribute, mixed $value, \Closure $fail) use ($driver): void {
                    if ($driver instanceof FirebaseDriver && filled($value) && FirebaseDriver::projectId((string) $value) === null) {
                        $fail(__('integrations.check.fcm_json'));
                    }
                });
        }

        $input = TextInput::make($field->key)->label($label)->default($field->default);

        $input = match ($field->type) {
            Field::SECRET => $input->password()->revealable()->autocomplete('new-password')
                ->helperText(fn (string $operation) => self::secretHelp($help, $operation))
                ->required(fn (string $operation) => $field->required && $operation === 'create'),
            Field::NUMBER => $input->numeric()->integer()->minValue(1)->maxValue(65535)->helperText($help)->required($field->required),
            Field::EMAIL => $input->email()->helperText($help)->required($field->required),
            Field::URL => $input->url()->helperText($help)->required($field->required),
            default => $input->helperText($help)->required($field->required),
        };

        return $input->extraInputAttributes(['dir' => 'ltr']);
    }

    /**
     * A translated line, or null when the key holds a group instead of a line.
     *
     * @param  array<string, string>  $replace
     */
    private static function text(string $key, array $replace = []): ?string
    {
        $line = __($key, $replace);

        return is_string($line) ? $line : null;
    }

    private static function secretHelp(?string $help, string $operation): ?string
    {
        if ($operation !== 'edit') {
            return $help;
        }

        return trim(($help ?? '').' '.__('integrations.fields.secret_kept'));
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('channel')
            ->emptyStateHeading(__('integrations.empty.heading'))
            ->emptyStateDescription(__('integrations.empty.description'))
            ->emptyStateIcon(Heroicon::OutlinedPuzzlePiece)
            ->columns([
                TextColumn::make('name')->label(__('integrations.fields.name'))->weight('semibold')->wrap()
                    ->description(fn (Integration $record) => __('integrations.drivers.'.$record->driver)
                        .(SignInCodes::on($record) ? ' · '.__('integrations.sign_in.badge') : '')),
                TextColumn::make('channel')->label(__('integrations.fields.channel'))->badge()
                    ->formatStateUsing(fn (IntegrationChannel $state) => $state->label())
                    ->icon(fn (IntegrationChannel $state) => $state->icon())
                    ->color('gray'),
                ToggleColumn::make('is_active')->label(__('integrations.fields.active')),
                // A never-checked provider shows a grey dash rather than nothing.
                IconColumn::make('check_ok')->label(__('integrations.columns.check'))
                    ->state(fn (Integration $record): string => match ($record->check_ok) {
                        true => 'ok',
                        false => 'failed',
                        null => 'never',
                    })
                    ->icon(fn (string $state) => match ($state) {
                        'ok' => Heroicon::OutlinedCheckCircle,
                        'failed' => Heroicon::OutlinedExclamationTriangle,
                        default => Heroicon::OutlinedMinusCircle,
                    })
                    ->color(fn (string $state) => match ($state) {
                        'ok' => 'success',
                        'failed' => 'danger',
                        default => 'gray',
                    })
                    ->tooltip(fn (Integration $record) => $record->check_message ?? __('integrations.columns.never_checked')),
                TextColumn::make('checked_at')->label(__('integrations.columns.checked_at'))
                    ->since()->placeholder(__('integrations.columns.never_checked'))
                    ->visibleFrom('2xl'),
            ])
            ->recordActions([
                self::checkAction(),
                self::signInCodesAction(),
                EditAction::make(),
                DeleteAction::make()
                    ->modalDescription(__('integrations.delete_help')),
            ]);
    }

    public static function checkAction(): Action
    {
        return Action::make('check')
            ->label(__('integrations.check.action'))
            ->icon(Heroicon::OutlinedSignal)
            ->color('gray')
            ->modalHeading(fn (Integration $record) => __('integrations.check.heading', ['name' => $record->name]))
            ->modalDescription(fn (Integration $record) => $record->driverInstance()?->checkNeedsRecipient()
                ? __('integrations.check.description_send')
                : __('integrations.check.description'))
            ->modalSubmitActionLabel(__('integrations.check.submit'))
            ->schema(fn (Integration $record) => $record->driverInstance()?->checkNeedsRecipient()
                ? [TextInput::make('recipient')->label(__('integrations.check.recipient'))
                    ->required()
                    ->email($record->channel === IntegrationChannel::Email)
                    ->default(fn () => $record->channel === IntegrationChannel::Email ? auth()->user()?->email : null)
                    ->extraInputAttributes(['dir' => 'ltr'])]
                : [])
            ->action(function (Integration $record, array $data): void {
                $result = app(Integrations::class)->check($record, isset($data['recipient']) ? (string) $data['recipient'] : null);
                $notification = Notification::make()->title($result->ok ? __('integrations.check.ok') : __('integrations.check.not_ok'))->body($result->message);
                ($result->ok ? $notification->success() : $notification->danger())->send();
            });
    }

    /**
     * Sign-in codes by WhatsApp. One window for the whole way: the first press
     * gets the message approved or sends a test code, the second takes the code
     * that arrived and switches over. Once on, the same button switches it off.
     */
    public static function signInCodesAction(): Action
    {
        $asksCode = fn (Integration $record): bool => ! SignInCodes::on($record) && SignInCodes::awaitingCode($record);

        return Action::make('signInCodes')
            ->label(__('integrations.sign_in.action'))
            ->icon(Heroicon::OutlinedDevicePhoneMobile)
            ->color('gray')
            ->visible(fn (Integration $record) => SignInCodes::supports($record))
            ->modalHeading(__('integrations.sign_in.heading'))
            ->modalWidth(Width::Large)
            ->modalDescription(fn (Integration $record) => SignInCodes::on($record)
                ? __('integrations.sign_in.description_on')
                : __('integrations.sign_in.description_off'))
            ->modalSubmitActionLabel(fn (Integration $record) => SignInCodes::on($record)
                ? __('integrations.sign_in.submit_off')
                : __('integrations.sign_in.submit_next'))
            ->schema([
                TextInput::make('phone')->label(__('integrations.sign_in.phone'))
                    ->helperText(__('integrations.sign_in.phone_help'))
                    ->tel()
                    ->required()
                    ->default(fn (Integration $record) => SignInCodes::testPhone($record))
                    ->visible(fn (Integration $record) => ! SignInCodes::on($record))
                    ->extraInputAttributes(['dir' => 'ltr']),
                TextInput::make('code')->label(__('integrations.sign_in.code'))
                    ->helperText(__('integrations.sign_in.code_help'))
                    ->visible($asksCode)
                    ->extraInputAttributes(['dir' => 'ltr', 'inputmode' => 'numeric', 'autocomplete' => 'one-time-code']),
            ])
            ->action(function (Action $action, Integration $record, array $data): void {
                $codes = app(SignInCodes::class);
                $step = match (true) {
                    SignInCodes::on($record) => $codes->stop($record),
                    filled($data['code'] ?? null) => $codes->confirm($record, (string) $data['code']),
                    default => $codes->prepare($record, (string) ($data['phone'] ?? '')),
                };

                Notification::make()->title(__('integrations.sign_in.heading'))->body($step->message)->status($step->status)->send();

                // Keep the window open: the code is typed into the same one.
                if ($step->goesOn) {
                    $action->halt();
                }
            });
    }

    /**
     * The settings as the edit form shows them: secrets left empty, so they
     * never reach the browser.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public static function hideSecrets(array $data): array
    {
        $driver = IntegrationDrivers::find($data['driver'] ?? null);
        if ($driver === null) {
            return $data;
        }
        foreach ($driver->fields() as $field) {
            if ($field->isSecret()) {
                $data['settings'][$field->key] = null;
            }
        }

        return $data;
    }

    /**
     * Secrets left empty on edit keep their saved value, and so does whether
     * the provider carries the sign-in codes, which the form doesn't show.
     *
     * @param  array<string, mixed>  $data
     * @param  array<string, mixed>  $saved
     * @return array<string, mixed>
     */
    public static function keepSecrets(array $data, Integration $record, array $saved): array
    {
        $driver = $record->driverInstance();
        $settings = is_array($data['settings'] ?? null) ? $data['settings'] : [];
        if ($driver !== null) {
            foreach ($driver->fields() as $field) {
                if ($field->isSecret() && blank($settings[$field->key] ?? null)) {
                    $settings[$field->key] = $saved[$field->key] ?? null;
                }
            }
        }
        if (array_key_exists(SignInCodes::SETTING, $saved)) {
            $settings[SignInCodes::SETTING] = $saved[SignInCodes::SETTING];
        }
        $data['settings'] = $settings;

        return $data;
    }

    public static function getPages(): array
    {
        return [
            'index' => ListIntegrations::route('/'),
            'create' => CreateIntegration::route('/create'),
            'edit' => EditIntegration::route('/{record}/edit'),
        ];
    }
}
