<?php

namespace App\Filament\Resources\Broadcasts;

use App\Domain\Branches\Models\Branch;
use App\Domain\Branches\Models\Company;
use App\Domain\Marketing\Broadcasts\BroadcastRunner;
use App\Domain\Marketing\Broadcasts\BroadcastStatus;
use App\Domain\Marketing\Campaigns\MarketingAccess;
use App\Domain\Marketing\Models\Broadcast;
use App\Domain\Marketing\Segments\Segment;
use App\Domain\Marketing\Segments\SegmentQuery;
use App\Domain\Menu\Models\Category;
use App\Filament\Navigation\AdminNavigationGroup;
use App\Filament\Resources\Broadcasts\Pages\CreateBroadcast;
use App\Filament\Resources\Broadcasts\Pages\EditBroadcast;
use App\Filament\Resources\Broadcasts\Pages\ListBroadcasts;
use App\Filament\Resources\Campaigns\CampaignResource;
use App\Filament\Support\MarketingForm;
use App\Models\User;
use BackedEnum;
use Closure;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Html;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\HtmlString;
use Illuminate\Validation\ValidationException;
use UnitEnum;

/**
 * One-off messages to a segment: a segment builder with a live audience
 * count, weighted A/B variants (each with its own words and optional
 * coupon), a schedule, and Send now / Cancel. Sent by marketing:broadcasts,
 * through the same caps, quiet hours and opt-outs as every campaign.
 */
class BroadcastResource extends Resource
{
    protected static string|UnitEnum|null $navigationGroup = AdminNavigationGroup::Marketing;

    protected static ?string $model = Broadcast::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedPaperAirplane;

    protected static ?int $navigationSort = 3;

    protected static ?string $recordTitleAttribute = 'name';

    public static function getNavigationLabel(): string
    {
        return __('marketing.admin.nav.broadcasts');
    }

    public static function getModelLabel(): string
    {
        return __('marketing.admin.broadcasts.model');
    }

    public static function getPluralModelLabel(): string
    {
        return __('marketing.admin.broadcasts.models');
    }

    /** @return Builder<Broadcast> */
    public static function getEloquentQuery(): Builder
    {
        return MarketingAccess::scope(Broadcast::query(), CampaignResource::user(), companyRowsVisible: false);
    }

    public static function timezone(): string
    {
        $companyId = CampaignResource::user()?->company_id;
        $timezone = $companyId === null ? null : Company::query()->whereKey($companyId)->value('timezone');

        return is_string($timezone) && $timezone !== '' ? $timezone : (string) config('app.timezone', 'UTC');
    }

    /**
     * Branches (delivery areas) the user may target.
     *
     * @return array<int, string>
     */
    public static function branchOptions(?int $brandId): array
    {
        $user = CampaignResource::user();
        if ($user === null || $user->company_id === null) {
            return [];
        }
        $brands = MarketingAccess::brandIds($user);

        /** @var array<int, string> */
        return Branch::withoutGlobalScopes()
            ->where('company_id', $user->company_id)
            ->when($brands !== null, fn (Builder $q) => $q->whereIn('brand_id', $brands ?: [0]))
            ->when($brandId !== null, fn (Builder $q) => $q->where('brand_id', $brandId))
            ->orderBy('name_en')
            ->pluck('name_en', 'id')
            ->all();
    }

    /** @return array<int, string> */
    public static function categoryOptions(?int $brandId): array
    {
        $brandIds = $brandId !== null ? [$brandId] : array_keys(CampaignResource::brandOptions());

        /** @var array<int, string> */
        return Category::withoutGlobalScopes()
            ->whereIn('brand_id', $brandIds ?: [0])
            ->orderBy('name_en')
            ->pluck('name_en', 'id')
            ->all();
    }

    /** "1,234 customers" for the segment being built. */
    public static function audienceCount(Get $get): int
    {
        $user = CampaignResource::user();
        if ($user === null || $user->company_id === null) {
            return 0;
        }

        $definition = is_array($get('segment')) ? $get('segment') : [];
        $brandId = is_numeric($get('brand_id')) ? (int) $get('brand_id') : null;
        if ($brandId !== null) {
            $definition['brand_id'] = $brandId;
        }

        return app(SegmentQuery::class)->count($user->company_id, $definition);
    }

    public static function form(Schema $schema): Schema
    {
        $field = fn (string $name): string => __('marketing.admin.broadcasts.fields.'.$name);
        $brandOf = fn (Get $get): ?int => is_numeric($get('brand_id')) ? (int) $get('brand_id') : null;

        return $schema->components([
            Section::make(__('marketing.admin.broadcasts.sections.details'))->columns(2)->schema([
                TextInput::make('name')->label($field('name'))->required()->maxLength(120),
                Select::make('brand_id')->label($field('brand'))
                    ->options(fn () => CampaignResource::brandOptions())
                    ->placeholder(__('marketing.admin.all_brands'))
                    ->required(fn () => ($user = CampaignResource::user()) !== null && ! MarketingAccess::isHq($user))
                    ->live(),
                DateTimePicker::make('scheduled_at')->label($field('scheduled_at'))
                    ->seconds(false)->native(false)->timezone(fn () => self::timezone())
                    ->minDate(fn (string $operation) => $operation === 'create' ? now()->subMinutes(5) : null)
                    ->helperText(fn () => __('marketing.admin.broadcasts.schedule_help', ['timezone' => self::timezone()])),
                Select::make('channel')->label($field('channel'))
                    ->options(['auto' => __('marketing.admin.channel.auto'), 'push' => __('marketing.admin.channel.push')])
                    ->default('auto')->selectablePlaceholder(false)->required()
                    ->helperText(__('marketing.admin.channel.help')),
                TextInput::make('link')->label($field('link'))->maxLength(255)
                    ->placeholder('/b/burger-house')->regex('#^/[^\s]*$#')
                    ->helperText(__('marketing.admin.broadcasts.link_help'))->columnSpanFull(),
            ]),

            Section::make(__('marketing.admin.broadcasts.sections.audience'))
                ->description(__('marketing.admin.broadcasts.audience_help'))
                ->columns(3)
                ->schema([
                    CheckboxList::make('segment.segment')->label($field('segments'))
                        ->options(Segment::options())->columns(5)->columnSpanFull()->live()
                        ->helperText(__('marketing.admin.broadcasts.segments_help')),
                    Toggle::make('segment.brand_only')->label($field('brand_only'))->inline(false)->live()
                        ->helperText(__('marketing.admin.broadcasts.brand_only_help')),
                    Toggle::make('segment.cross_brand')->label($field('cross_brand'))->inline(false)->live()
                        ->helperText(__('marketing.admin.broadcasts.cross_brand_help')),
                    Select::make('segment.favorite_category_id')->label($field('favorite_category'))
                        ->options(fn (Get $get) => self::categoryOptions($brandOf($get)))
                        ->searchable()->live(),
                    Select::make('segment.branch_ids')->label($field('areas'))
                        ->options(fn (Get $get) => self::branchOptions($brandOf($get)))
                        ->multiple()->searchable()->live()->columnSpan(2)
                        ->helperText(__('marketing.admin.broadcasts.areas_help')),
                    TextInput::make('segment.min_orders')->label($field('min_orders'))
                        ->numeric()->integer()->minValue(0)->live(onBlur: true),
                    TextInput::make('segment.last_order_days_gt')->label($field('last_order_days_gt'))
                        ->numeric()->integer()->minValue(0)->suffix(__('marketing.admin.days'))->live(onBlur: true),
                    Html::make(function (Get $get): HtmlString {
                        $count = self::audienceCount($get);

                        return new HtmlString(
                            '<div style="border-radius:.9rem;padding:.8rem 1rem;border:1px solid rgb(0 0 0 / .08);background:rgb(250 250 249)">'
                            .'<div style="font-size:.72rem;letter-spacing:.04em;text-transform:uppercase;color:rgb(120 113 108)">'.e(__('marketing.admin.broadcasts.audience')).'</div>'
                            .'<div style="font-size:1.6rem;font-weight:700;font-variant-numeric:tabular-nums;color:rgb(28 25 23)">'.e(number_format($count)).'</div>'
                            .'<div style="font-size:.75rem;color:rgb(120 113 108)">'.e(trans_choice('marketing.admin.broadcasts.audience_unit', $count)).'</div>'
                            .'</div>'
                        );
                    })->columnSpan(2),
                ]),

            Section::make(__('marketing.admin.broadcasts.sections.variants'))
                ->description(__('marketing.admin.broadcasts.variants_help'))
                ->schema([
                    Repeater::make('variants')->hiddenLabel()
                        ->minItems(1)->maxItems(4)->reorderable(false)->collapsible()
                        ->default([['key' => 'A', 'weight' => 100, 'reward' => ['type' => 'none', 'valid_days' => 7]]])
                        ->addActionLabel(__('marketing.admin.broadcasts.add_variant'))
                        ->itemLabel(fn (array $state): string => __('marketing.admin.broadcasts.variant', ['key' => (string) ($state['key'] ?? '?')]))
                        ->columns(3)
                        ->schema([
                            TextInput::make('key')->label($field('variant_key'))->required()->maxLength(16)->alphaDash()->distinct(),
                            TextInput::make('weight')->label($field('weight'))->numeric()->integer()->required()->minValue(0)->maxValue(100)->default(50)
                                ->helperText(__('marketing.admin.broadcasts.weight_help')),
                            MarketingForm::copyTabs('copy', true),
                            ...MarketingForm::rewardFields('reward'),
                        ]),
                ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        $field = fn (string $name): string => __('marketing.admin.broadcasts.fields.'.$name);

        return $table
            ->defaultSort('created_at', 'desc')
            ->modifyQueryUsing(fn (Builder $query) => $query->with('brand:id,name_en')
                ->withCount(['messages as opens_count' => fn (Builder $q) => $q->whereNotNull('opened_at')]))
            ->columns([
                TextColumn::make('name')->label($field('name'))->searchable()->weight('semibold')
                    ->description(fn (Broadcast $record) => $record->brand->name_en ?? __('marketing.admin.all_brands')),
                TextColumn::make('status')->label($field('status'))->badge()
                    ->formatStateUsing(fn (BroadcastStatus $state) => $state->label())
                    ->color(fn (BroadcastStatus $state) => $state->color()),
                TextColumn::make('scheduled_at')->label($field('scheduled_at'))
                    ->dateTime('Y-m-d H:i')->timezone(fn () => self::timezone())->placeholder('—')->sortable(),
                TextColumn::make('variants')->label($field('variants'))
                    ->state(fn (Broadcast $record) => count($record->variants)),
                TextColumn::make('audience_count')->label($field('audience'))->numeric(),
                TextColumn::make('sent_count')->label($field('sent'))->numeric(),
                TextColumn::make('opens_count')->label($field('opens'))->numeric(),
            ])
            ->filters([
                SelectFilter::make('status')->label($field('status'))
                    ->options(collect(BroadcastStatus::cases())->mapWithKeys(fn (BroadcastStatus $s) => [$s->value => $s->label()])->all()),
            ])
            ->recordActions([
                EditAction::make(),
                self::sendNowAction(),
                self::cancelAction(),
                DeleteAction::make(),
            ]);
    }

    public static function sendNowAction(): Action
    {
        return Action::make('sendNow')
            ->label(__('marketing.admin.broadcasts.send_now'))
            ->icon(Heroicon::OutlinedPaperAirplane)
            ->color('primary')
            ->requiresConfirmation()
            ->modalDescription(fn (Broadcast $record) => __('marketing.admin.broadcasts.send_now_confirm', [
                'count' => number_format(app(BroadcastRunner::class)->audience($record)->count()),
            ]))
            ->visible(fn (Broadcast $record) => Gate::allows('send', $record))
            ->action(function (Broadcast $record): void {
                Gate::authorize('send', $record);
                app(BroadcastRunner::class)->sendNow($record);
                Notification::make()->success()->title(__('marketing.admin.broadcasts.sending_soon'))->send();
            });
    }

    public static function cancelAction(): Action
    {
        return Action::make('cancel')
            ->label(__('marketing.admin.broadcasts.cancel'))
            ->icon(Heroicon::OutlinedNoSymbol)
            ->color('danger')
            ->requiresConfirmation()
            ->visible(fn (Broadcast $record) => Gate::allows('cancel', $record))
            ->action(function (Broadcast $record): void {
                Gate::authorize('cancel', $record);
                app(BroadcastRunner::class)->cancel($record);
                Notification::make()->success()->title(__('marketing.admin.broadcasts.cancelled'))->send();
            });
    }

    /**
     * Stored variants → form state.
     *
     * @param  array<int, mixed>  $variants
     * @return list<array<string, mixed>>
     */
    public static function variantsToForm(array $variants): array
    {
        return array_values(array_map(fn (mixed $v) => [
            'key' => (string) ($v['key'] ?? 'A'),
            'weight' => (int) ($v['weight'] ?? 0),
            'copy' => MarketingForm::copyToForm(is_array($v['copy'] ?? null) ? $v['copy'] : null),
            'reward' => MarketingForm::rewardToForm(is_array($v['reward'] ?? null) ? $v['reward'] : null),
        ], array_filter($variants, 'is_array')));
    }

    /**
     * A submitted form → the row's columns. The status follows the schedule:
     * a time makes it scheduled, none keeps it a draft.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public static function dehydrate(array $data): array
    {
        $user = CampaignResource::user();
        $brandId = is_numeric($data['brand_id'] ?? null) ? (int) $data['brand_id'] : null;

        if ($user === null || $user->company_id === null || ! MarketingAccess::canManage($user, $user->company_id, $brandId)) {
            throw ValidationException::withMessages(['data.brand_id' => __('marketing.admin.campaigns.brand_not_allowed')]);
        }

        $variants = [];
        foreach ((array) ($data['variants'] ?? []) as $variant) {
            if (! is_array($variant)) {
                continue;
            }
            $variants[] = [
                'key' => (string) ($variant['key'] ?? 'A'),
                'weight' => max(0, (int) ($variant['weight'] ?? 0)),
                'copy' => MarketingForm::copyFromForm(is_array($variant['copy'] ?? null) ? $variant['copy'] : null) ?? [],
                'reward' => MarketingForm::rewardFromForm(is_array($variant['reward'] ?? null) ? $variant['reward'] : null),
            ];
        }

        if ($variants === [] || array_sum(array_column($variants, 'weight')) <= 0) {
            throw ValidationException::withMessages(['data.variants' => __('marketing.admin.broadcasts.weights_required')]);
        }

        $link = trim((string) ($data['link'] ?? ''));

        return [
            ...$data,
            'company_id' => $user->company_id,
            'brand_id' => $brandId,
            'segment' => SegmentQuery::normalize(is_array($data['segment'] ?? null) ? $data['segment'] : null) ?: null,
            'variants' => $variants,
            'channel' => ($data['channel'] ?? 'auto') === 'push' ? 'push' : 'auto',
            'link' => $link === '' ? null : $link,
            'status' => filled($data['scheduled_at'] ?? null) ? BroadcastStatus::Scheduled : BroadcastStatus::Draft,
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListBroadcasts::route('/'),
            'create' => CreateBroadcast::route('/create'),
            'edit' => EditBroadcast::route('/{record}/edit'),
        ];
    }

    public static function resolveRecordRouteBinding(int|string $key, ?Closure $modifyQuery = null): ?Model
    {
        return ctype_digit((string) $key) ? parent::resolveRecordRouteBinding($key, $modifyQuery) : null;
    }
}
