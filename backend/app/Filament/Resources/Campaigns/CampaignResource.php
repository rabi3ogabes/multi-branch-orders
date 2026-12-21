<?php

namespace App\Filament\Resources\Campaigns;

use App\Domain\Branches\Models\Brand;
use App\Domain\Marketing\Campaigns\CampaignTrigger;
use App\Domain\Marketing\Campaigns\DatabaseCampaignCatalog;
use App\Domain\Marketing\Campaigns\MarketingAccess;
use App\Domain\Marketing\Models\Campaign;
use App\Filament\Navigation\AdminNavigationGroup;
use App\Filament\Resources\Campaigns\Pages\CreateCampaign;
use App\Filament\Resources\Campaigns\Pages\EditCampaign;
use App\Filament\Resources\Campaigns\Pages\ListCampaigns;
use App\Filament\Support\MarketingForm;
use App\Models\User;
use BackedEnum;
use Closure;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\TimePicker;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ToggleColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use UnitEnum;

/**
 * The automatic campaigns: on/off, cooldown, the trigger's own knobs, the
 * reward and the EN/AR words with a live preview. HQ edits the company
 * defaults and any brand's override; a brand manager sees the defaults and
 * runs their brands' overrides ("Customize for my brand").
 */
class CampaignResource extends Resource
{
    protected static string|UnitEnum|null $navigationGroup = AdminNavigationGroup::Marketing;

    protected static ?string $model = Campaign::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedMegaphone;

    protected static ?int $navigationSort = 2;

    protected static ?string $recordTitleAttribute = 'name';

    public static function getNavigationLabel(): string
    {
        return __('marketing.admin.nav.campaigns');
    }

    public static function getModelLabel(): string
    {
        return __('marketing.admin.campaigns.model');
    }

    public static function getPluralModelLabel(): string
    {
        return __('marketing.admin.campaigns.models');
    }

    /** @return Builder<Campaign> */
    public static function getEloquentQuery(): Builder
    {
        return MarketingAccess::scope(Campaign::query(), self::user(), companyRowsVisible: true);
    }

    public static function user(): ?User
    {
        $user = auth()->user();

        return $user instanceof User ? $user : null;
    }

    /** @return array<string, string> */
    public static function triggerOptions(): array
    {
        $options = [];
        foreach (CampaignTrigger::cases() as $trigger) {
            if ($trigger !== CampaignTrigger::Broadcast) {
                $options[$trigger->value] = __('marketing.triggers.'.$trigger->value);
            }
        }

        return $options;
    }

    /**
     * Brands the signed-in user may create campaigns for.
     *
     * @return array<int, string>
     */
    public static function brandOptions(): array
    {
        $user = self::user();
        if ($user === null || $user->company_id === null) {
            return [];
        }

        $brands = MarketingAccess::brandIds($user);

        /** @var array<int, string> */
        return Brand::withoutGlobalScopes()
            ->where('company_id', $user->company_id)
            ->when($brands !== null, fn (Builder $q) => $q->whereIn('id', $brands ?: [0]))
            ->orderBy('sort')->orderBy('name_en')
            ->pluck('name_en', 'id')
            ->all();
    }

    public static function triggerOf(Get $get): ?CampaignTrigger
    {
        $state = $get('trigger');

        return $state instanceof CampaignTrigger ? $state : CampaignTrigger::tryFrom((string) $state);
    }

    public static function form(Schema $schema): Schema
    {
        $is = fn (CampaignTrigger ...$triggers) => fn (Get $get): bool => in_array(self::triggerOf($get), $triggers, true);
        $field = fn (string $name): string => __('marketing.admin.campaigns.fields.'.$name);
        $catalog = app(DatabaseCampaignCatalog::class);

        return $schema->components([
            Section::make(__('marketing.admin.campaigns.sections.campaign'))->columns(2)->schema([
                Select::make('trigger')->label($field('trigger'))
                    ->options(self::triggerOptions())
                    ->required()->live()->disabledOn('edit')
                    ->afterStateUpdated(function (Set $set, Get $get, mixed $state): void {
                        $trigger = CampaignTrigger::tryFrom((string) $state);
                        if ($trigger === null) {
                            return;
                        }
                        $set('params', self::paramsToForm($trigger, []));
                        if (blank($get('name'))) {
                            $set('name', __('marketing.triggers.'.$trigger->value));
                        }
                    }),
                Select::make('brand_id')->label($field('brand'))
                    ->options(fn () => self::brandOptions())
                    ->placeholder(__('marketing.admin.all_brands'))
                    ->required(fn () => ($user = self::user()) !== null && ! MarketingAccess::isHq($user))
                    ->disabledOn('edit'),
                TextInput::make('name')->label($field('name'))->required()->maxLength(120),
                Toggle::make('enabled')->label($field('enabled'))->default(true)->inline(false)
                    ->helperText(__('marketing.admin.campaigns.enabled_help')),
                TextInput::make('cooldown_hours')->label($field('cooldown'))
                    ->numeric()->integer()->minValue(0)->maxValue(87600)->suffix(__('marketing.admin.hours'))
                    ->placeholder(fn (Get $get) => (string) (self::triggerOf($get)?->defaultCooldownHours() ?? ''))
                    ->helperText(__('marketing.admin.campaigns.cooldown_help')),
                Select::make('params.channel')->label($field('channel'))
                    ->options(['auto' => __('marketing.admin.channel.auto'), 'push' => __('marketing.admin.channel.push')])
                    ->default('auto')->selectablePlaceholder(false)
                    ->helperText(__('marketing.admin.channel.help')),
            ]),

            Section::make(__('marketing.admin.campaigns.sections.rules'))
                ->description(fn (Get $get) => ($t = self::triggerOf($get)) !== null ? __('marketing.admin.campaigns.rules_help.'.$t->value) : null)
                ->columns(3)
                ->visible(fn (Get $get) => self::triggerOf($get) !== null)
                ->schema([
                    TextInput::make('params.delay_minutes')->label($field('delay_minutes'))->numeric()->integer()->minValue(0)->maxValue(1440)->suffix(__('marketing.admin.minutes'))
                        ->visible($is(CampaignTrigger::Welcome)),
                    TextInput::make('params.after_minutes')->label($field('after_minutes'))->numeric()->integer()->minValue(1)->maxValue(1440)->suffix(__('marketing.admin.minutes'))
                        ->visible($is(CampaignTrigger::AbandonedCart, CampaignTrigger::RatingRequest)),
                    TextInput::make('params.low_stars')->label($field('low_stars'))->numeric()->integer()->minValue(1)->maxValue(4)->suffix('★')
                        ->visible($is(CampaignTrigger::RatingRequest)),
                    TimePicker::make('params.send_at')->label($field('send_at'))->seconds(false)->format('H:i')
                        ->visible($is(CampaignTrigger::Birthday)),
                    TextInput::make('params.bonus_points')->label($field('bonus_points'))->numeric()->integer()->minValue(0)->maxValue(100000)
                        ->visible($is(CampaignTrigger::Birthday)),
                    TextInput::make('params.after_orders')->label($field('after_orders'))->numeric()->integer()->minValue(1)->maxValue(50)
                        ->visible($is(CampaignTrigger::CrossBrand)),
                    TextInput::make('params.days_before')->label($field('days_before'))->numeric()->integer()->minValue(1)->maxValue(60)->suffix(__('marketing.admin.days'))
                        ->visible($is(CampaignTrigger::PointsExpiring)),
                    TextInput::make('params.load_below_percent')->label($field('load_below_percent'))->numeric()->integer()->minValue(1)->maxValue(100)->suffix('%')
                        ->visible($is(CampaignTrigger::IdleCapacity)),
                    TextInput::make('params.for_minutes')->label($field('for_minutes'))->numeric()->integer()->minValue(1)->maxValue(240)->suffix(__('marketing.admin.minutes'))
                        ->visible($is(CampaignTrigger::IdleCapacity)),
                    TextInput::make('params.offer_minutes')->label($field('offer_minutes'))->numeric()->integer()->minValue(10)->maxValue(1440)->suffix(__('marketing.admin.minutes'))
                        ->visible($is(CampaignTrigger::IdleCapacity)),
                    Repeater::make('params.steps')->label($field('steps'))
                        ->visible($is(CampaignTrigger::WinBack))
                        ->columnSpanFull()->columns(2)->minItems(1)->maxItems(6)->reorderable(false)
                        ->addActionLabel(__('marketing.admin.campaigns.add_step'))
                        ->schema([
                            TextInput::make('days')->label($field('step_days'))->numeric()->integer()->required()->minValue(1)->maxValue(365)->suffix(__('marketing.admin.days')),
                            TextInput::make('percent')->label($field('step_percent'))->numeric()->integer()->required()->minValue(0)->maxValue(100)->suffix('%'),
                        ]),
                    Repeater::make('params.rules')->label($field('moments'))
                        ->visible($is(CampaignTrigger::Moment))
                        ->columnSpanFull()->columns(4)->minItems(1)->maxItems(12)->reorderable(false)
                        ->addActionLabel(__('marketing.admin.campaigns.add_moment'))
                        ->schema([
                            Select::make('kind')->label($field('moment_kind'))->required()
                                ->options(['lunch' => __('marketing.admin.moments.lunch'), 'late_night' => __('marketing.admin.moments.late_night'), 'rainy' => __('marketing.admin.moments.rainy')]),
                            CheckboxList::make('days')->label($field('moment_days'))->required()->columns(4)->columnSpan(2)
                                ->options(collect(range(1, 7))->mapWithKeys(fn (int $d) => [$d => __('marketing.admin.weekdays.'.$d)])->all()),
                            TimePicker::make('from')->label($field('moment_from'))->seconds(false)->format('H:i')->required(),
                            TimePicker::make('to')->label($field('moment_to'))->seconds(false)->format('H:i')->required(),
                        ]),
                ]),

            Section::make(fn (Get $get) => self::triggerOf($get) === CampaignTrigger::Birthday
                ? __('marketing.admin.campaigns.sections.birthday_treat')
                : __('marketing.admin.campaigns.sections.reward'))
                ->description(fn (Get $get) => self::triggerOf($get) === CampaignTrigger::Birthday
                    ? __('marketing.admin.campaigns.birthday_treat_help')
                    : __('marketing.admin.campaigns.reward_help'))
                ->columns(3)
                ->schema(MarketingForm::rewardFields('reward')),

            Section::make(__('marketing.admin.campaigns.sections.message'))
                ->description(__('marketing.admin.campaigns.message_help'))
                ->schema([
                    MarketingForm::copyTabs('copy', false, fn (string $locale, string $part, Get $get): string => $catalog->defaultText(self::triggerOf($get) ?? CampaignTrigger::Broadcast, $part, $locale)),
                ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        $field = fn (string $name): string => __('marketing.admin.campaigns.fields.'.$name);

        return $table
            ->defaultSort('trigger')
            ->modifyQueryUsing(fn (Builder $query) => $query->with('brand:id,name_en'))
            ->columns([
                TextColumn::make('name')->label($field('name'))->searchable()->weight('semibold')
                    ->description(fn (Campaign $record) => __('marketing.triggers.'.$record->trigger->value)),
                TextColumn::make('brand.name_en')->label($field('brand'))->placeholder(__('marketing.admin.all_brands'))->badge()->color('gray'),
                ToggleColumn::make('enabled')->label($field('enabled'))
                    ->disabled(fn (Campaign $record) => ! Gate::allows('update', $record)),
                TextColumn::make('cooldown_hours')->label($field('cooldown'))
                    ->state(fn (Campaign $record) => $record->cooldown_hours ?? $record->trigger->defaultCooldownHours())
                    ->formatStateUsing(fn (int $state) => self::duration($state)),
                TextColumn::make('reward')->label($field('reward'))
                    ->state(fn (Campaign $record) => MarketingForm::rewardSummary($record->reward)),
                TextColumn::make('updated_at')->label($field('updated_at'))->since()->sortable()->toggleable(),
            ])
            ->filters([
                SelectFilter::make('trigger')->label($field('trigger'))->options(self::triggerOptions()),
                SelectFilter::make('brand_id')->label($field('brand'))->options(fn () => self::brandOptions()),
            ])
            ->recordActions([
                EditAction::make(),
                ViewAction::make()->visible(fn (Campaign $record) => ! Gate::allows('update', $record)),
                self::customizeAction(),
            ]);
    }

    /** A brand manager copies a company default into their brand's own campaign. */
    public static function customizeAction(): Action
    {
        return Action::make('customize')
            ->label(__('marketing.admin.campaigns.customize'))
            ->icon(Heroicon::OutlinedPaintBrush)
            ->visible(function (Campaign $record): bool {
                $user = self::user();

                return $record->brand_id === null && $user !== null && ! MarketingAccess::isHq($user) && MarketingAccess::canUse($user);
            })
            ->schema([
                Select::make('brand_id')->label(__('marketing.admin.campaigns.fields.brand'))
                    ->options(fn () => self::brandOptions())
                    ->default(function (): ?int {
                        $options = self::brandOptions();

                        return count($options) === 1 ? (int) array_key_first($options) : null;
                    })
                    ->required(),
            ])
            ->action(function (Campaign $record, array $data, Action $action): void {
                $user = self::user();
                $brandId = (int) $data['brand_id'];
                if ($user === null || ! MarketingAccess::canManage($user, $record->company_id, $brandId)) {
                    abort(403);
                }

                $copy = Campaign::query()->firstOrCreate(
                    ['company_id' => $record->company_id, 'brand_id' => $brandId, 'trigger' => $record->trigger->value],
                    [
                        'name' => $record->name,
                        'enabled' => $record->enabled,
                        'cooldown_hours' => $record->cooldown_hours,
                        'params' => $record->params,
                        'reward' => $record->reward,
                        'copy' => $record->copy,
                    ],
                );

                $action->redirect(self::getUrl('edit', ['record' => $copy]));
            });
    }

    /**
     * Stored params → form state: the trigger's defaults with the stored
     * values on top, in the shapes the fields expect.
     *
     * @param  array<string, mixed>  $stored
     * @return array<string, mixed>
     */
    public static function paramsToForm(CampaignTrigger $trigger, array $stored): array
    {
        return ['channel' => 'auto', ...array_replace($trigger->params(), $stored)];
    }

    /**
     * Form state → stored params: only the trigger's own keys (plus the
     * channel hint), numbers as integers.
     *
     * @param  array<string, mixed>  $state
     * @return array<string, mixed>
     */
    public static function paramsFromForm(CampaignTrigger $trigger, array $state): array
    {
        $params = ['channel' => ($state['channel'] ?? 'auto') === 'push' ? 'push' : 'auto'];

        foreach ($trigger->params() as $key => $default) {
            $value = $state[$key] ?? $default;
            $params[$key] = match ($key) {
                'steps' => collect(is_array($value) ? $value : [])
                    ->map(fn (mixed $step) => ['days' => (int) ($step['days'] ?? 0), 'percent' => (int) ($step['percent'] ?? 0)])
                    ->filter(fn (array $step) => $step['days'] > 0)
                    ->sortBy('days')->values()->all(),
                'rules' => collect(is_array($value) ? $value : [])
                    ->map(fn (mixed $rule) => [
                        'kind' => (string) ($rule['kind'] ?? 'lunch'),
                        'days' => array_values(array_map('intval', (array) ($rule['days'] ?? []))),
                        'from' => substr((string) ($rule['from'] ?? ''), 0, 5),
                        'to' => substr((string) ($rule['to'] ?? ''), 0, 5),
                    ])->values()->all(),
                'send_at' => substr((string) $value, 0, 5),
                default => is_numeric($value) ? (int) $value : $default,
            };
        }

        return $params;
    }

    /**
     * Turns a submitted form into the row's columns.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public static function dehydrate(array $data, CampaignTrigger $trigger): array
    {
        $data['params'] = self::paramsFromForm($trigger, is_array($data['params'] ?? null) ? $data['params'] : []);
        $data['reward'] = MarketingForm::rewardFromForm(is_array($data['reward'] ?? null) ? $data['reward'] : null);
        $data['copy'] = MarketingForm::copyFromForm(is_array($data['copy'] ?? null) ? $data['copy'] : null);
        $data['cooldown_hours'] = is_numeric($data['cooldown_hours'] ?? null) ? (int) $data['cooldown_hours'] : null;

        return $data;
    }

    /**
     * Checks a new campaign's brand and that it is the only one for its trigger.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public static function prepareCreate(array $data): array
    {
        $user = self::user();
        $trigger = CampaignTrigger::tryFrom((string) ($data['trigger'] ?? ''));
        $brandId = is_numeric($data['brand_id'] ?? null) ? (int) $data['brand_id'] : null;

        if ($user === null || $user->company_id === null || $trigger === null || $trigger === CampaignTrigger::Broadcast) {
            throw ValidationException::withMessages(['data.trigger' => __('marketing.admin.campaigns.invalid')]);
        }
        if (! MarketingAccess::canManage($user, $user->company_id, $brandId)) {
            throw ValidationException::withMessages(['data.brand_id' => __('marketing.admin.campaigns.brand_not_allowed')]);
        }

        $taken = Campaign::query()
            ->where('company_id', $user->company_id)
            ->where('trigger', $trigger->value)
            ->when($brandId === null, fn (Builder $q) => $q->whereNull('brand_id'), fn (Builder $q) => $q->where('brand_id', $brandId))
            ->exists();
        if ($taken) {
            throw ValidationException::withMessages(['data.trigger' => __('marketing.admin.campaigns.already_exists')]);
        }

        return [...self::dehydrate($data, $trigger), 'company_id' => $user->company_id, 'brand_id' => $brandId, 'trigger' => $trigger->value];
    }

    public static function duration(int $hours): string
    {
        return match (true) {
            $hours === 0 => __('marketing.admin.duration.none'),
            $hours >= 24 * 365 => __('marketing.admin.duration.once'),
            $hours % 24 === 0 => trans_choice('marketing.admin.duration.days', intdiv($hours, 24), ['count' => intdiv($hours, 24)]),
            default => trans_choice('marketing.admin.duration.hours', $hours, ['count' => $hours]),
        };
    }

    public static function getPages(): array
    {
        return [
            'index' => ListCampaigns::route('/'),
            'create' => CreateCampaign::route('/create'),
            'edit' => EditCampaign::route('/{record}/edit'),
        ];
    }

    /**
     * Records are only ever addressed by numeric id; anything else is a 404,
     * not a database type error.
     */
    public static function resolveRecordRouteBinding(int|string $key, ?Closure $modifyQuery = null): ?Model
    {
        return ctype_digit((string) $key) ? parent::resolveRecordRouteBinding($key, $modifyQuery) : null;
    }
}
