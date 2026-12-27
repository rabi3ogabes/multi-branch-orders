<?php

namespace App\Filament\Pages;

use App\Domain\Branches\Models\Branch;
use App\Domain\Branches\Models\Brand;
use App\Domain\Identity\Enums\Role;
use App\Domain\Shared\Settings\SettingDefinitions;
use App\Domain\Shared\Settings\SettingLevel;
use App\Domain\Shared\Settings\SettingScope;
use App\Domain\Shared\Settings\SettingsService;
use App\Filament\Navigation\AdminNavigationGroup;
use App\Models\User;
use BackedEnum;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\TimePicker;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Str;
use UnitEnum;

/**
 * Tunes the automation engines per company, brand or branch. A value set
 * here overrides the level above; saving a value equal to the inherited
 * one removes the override, so levels keep inheriting future changes.
 *
 * @property-read Schema $form
 * @property-read Schema $scopeSchema
 */
class AutomationSettings extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedAdjustmentsHorizontal;

    protected static string|UnitEnum|null $navigationGroup = AdminNavigationGroup::Settings;

    protected string $view = 'filament.pages.automation-settings';

    /** "company:1", "brand:3" or "branch:12". */
    public ?string $scope = null;

    /** @var array<string, mixed> */
    public array $data = [];

    /**
     * What the person may tune, and where the picked scope sits: worked out
     * once per request. Every field on the page asks for both.
     *
     * @var array<string, string>|null
     */
    private ?array $scopeOptions = null;

    /** @var array<string, SettingScope> by scope ("brand:3") */
    private array $scopes = [];

    public static function getNavigationLabel(): string
    {
        return __('admin_automation.title');
    }

    public function getTitle(): string
    {
        return __('admin_automation.title');
    }

    public static function canAccess(): bool
    {
        $user = auth()->user();

        $panel = filament()->getPanel('admin');

        return $user instanceof User && $panel !== null && $user->canAccessPanel($panel);
    }

    public function mount(): void
    {
        $this->scope = array_key_first($this->scopeOptions());
        $this->loadValues();
    }

    public function form(Schema $schema): Schema
    {
        $sections = [];
        foreach (collect(SettingDefinitions::all())->groupBy('group', preserveKeys: true) as $group => $definitions) {
            $sections[] = Section::make(__("admin_automation.groups.{$group}"))->columns(2)->schema(
                $definitions->map(fn (array $def, string $key) => $this->field($key, $def))->values()->all()
            );
        }

        return $schema->statePath('data')->components($sections);
    }

    public function scopeSchema(Schema $schema): Schema
    {
        return $schema->components([
            Select::make('scope')->label(__('admin_automation.apply_to'))
                ->options($this->scopeOptions())
                ->required()->searchable()->selectablePlaceholder(false)
                ->live()
                ->afterStateUpdated(fn () => $this->loadValues()),
        ]);
    }

    public function save(): void
    {
        $values = $this->form->getState();
        [$level, $id] = $this->parseScope();
        $service = app(SettingsService::class);
        $scope = $this->currentScope();
        $parent = $this->parentScope();

        // Only what changed is written: a save touches one or two of ~100 settings.
        foreach (SettingDefinitions::all() as $key => $def) {
            $value = $this->cast($values[$this->stateKey($key)] ?? null, $def['type']);
            $setHere = $service->sourceOf($key, $scope) === $level;
            if ($value === $this->cast($service->get($key, $parent), $def['type'])) {
                if ($setHere) {
                    $service->forget($key, $level, $id);
                }
            } elseif (! $setHere || $service->get($key, $scope) !== $value) {
                $service->set($key, $value, $level, $id);
            }
        }

        $this->loadValues();
        Notification::make()->title(__('admin_automation.saved'))->body(__('admin_automation.saved_body'))->success()->send();
    }

    public function resetToInherited(): void
    {
        [$level, $id] = $this->parseScope();
        $service = app(SettingsService::class);
        $scope = $this->currentScope();
        foreach (array_keys(SettingDefinitions::all()) as $key) {
            if ($service->sourceOf($key, $scope) === $level) {
                $service->forget($key, $level, $id);
            }
        }

        $this->loadValues();
        Notification::make()->title(__('admin_automation.reset_done'))->success()->send();
    }

    /**
     * Where a key's current value comes from, for the field hint.
     */
    public function sourceLabel(string $key): string
    {
        $source = app(SettingsService::class)->sourceOf($key, $this->currentScope());
        [$level] = $this->parseScope();

        return match (true) {
            $source === $level => __('admin_automation.source.here'),
            $source === null => __('admin_automation.source.default'),
            default => __('admin_automation.source.from', ['level' => __("admin_automation.levels.{$source->value}")]),
        };
    }

    /**
     * @return array<string, string>
     */
    public function scopeOptions(): array
    {
        return $this->scopeOptions ??= $this->findScopeOptions();
    }

    /**
     * @return array<string, string>
     */
    private function findScopeOptions(): array
    {
        /** @var User $user */
        $user = auth()->user();
        $options = [];

        if ($user->hasRole(Role::HqAdmin->value) && $user->company_id !== null) {
            $options['company:'.$user->company_id] = __('admin_automation.scopes.company');
        }
        // Tenant scoping limits these lists to what the user may see.
        if ($user->hasAnyRole([Role::HqAdmin->value, Role::BrandManager->value])) {
            foreach (Brand::orderBy('sort')->get() as $brand) {
                if ($user->can('update', $brand)) {
                    $options['brand:'.$brand->id] = __('admin_automation.scopes.brand', ['name' => $brand->name_en]);
                }
            }
        }
        foreach (Branch::with('brand')->orderBy('brand_id')->get() as $branch) {
            if ($user->can('update', $branch)) {
                $options['branch:'.$branch->id] = __('admin_automation.scopes.branch', ['brand' => $branch->brand->name_en, 'name' => $branch->name_en]);
            }
        }

        return $options;
    }

    private function loadValues(): void
    {
        if ($this->scope === null) {
            return;
        }
        abort_unless(array_key_exists($this->scope, $this->scopeOptions()), 403);

        $service = app(SettingsService::class);
        $scope = $this->currentScope();
        $state = [];
        foreach (SettingDefinitions::all() as $key => $def) {
            $state[$this->stateKey($key)] = $service->get($key, $scope);
        }

        $this->form->fill($state);
    }

    /**
     * @param  array{group: string, type: string, min?: int, max?: int, suffix?: string, options?: list<int>}  $def
     */
    private function field(string $key, array $def): Toggle|TextInput|TimePicker|Select
    {
        $name = $this->stateKey($key);
        $field = match (true) {
            isset($def['options']) => Select::make($name)->required()->selectablePlaceholder(false)
                ->options(fn (): array => $this->choices($key, $def, app(SettingsService::class)->get($key, $this->currentScope()))),
            default => $this->typedField($name, $def),
        };
        $help = self::text("settings.{$key}.help");

        return $field->label(self::text("settings.{$key}.label"))
            ->helperText($help === '' ? null : $help)
            ->hint(fn () => $this->sourceLabel($key));
    }

    /**
     * @param  array{group: string, type: string, min?: int, max?: int, suffix?: string, options?: list<int>}  $def
     */
    private function typedField(string $name, array $def): Toggle|TextInput|TimePicker
    {
        return match ($def['type']) {
            'bool' => Toggle::make($name)->inline(false),
            'time' => TimePicker::make($name)->seconds(false)->format('H:i')->required(),
            'string' => $this->hourRangesField($name),
            default => TextInput::make($name)->integer()->required()
                ->minValue($def['min'] ?? 0)->maxValue($def['max'] ?? PHP_INT_MAX)
                ->suffix(isset($def['suffix']) ? self::text("suffixes.{$def['suffix']}") : null),
        };
    }

    /**
     * The picker's choices, value => label. A saved value that is no longer
     * on the list (set before it existed) stays a choice, so opening and
     * saving the page never changes it.
     *
     * @param  array{group: string, type: string, min?: int, max?: int, suffix?: string, options?: list<int>}  $def
     * @return array<int, string>
     */
    private function choices(string $key, array $def, mixed $current): array
    {
        $values = $def['options'] ?? [];
        if (is_numeric($current) && ! in_array((int) $current, $values, true)) {
            $values[] = (int) $current;
            sort($values);
        }

        $choices = [];
        foreach ($values as $value) {
            $named = "settings.{$key}.options.{$value}";
            $choices[$value] = trans()->has("admin_automation.{$named}")
                ? self::text($named)
                : self::amount($value, $def['suffix'] ?? null);
        }

        return $choices;
    }

    /** "300 m", "2 km", "15 min": metres from 1000 read as kilometres. */
    private static function amount(int $value, ?string $suffix): string
    {
        if ($suffix === 'm' && $value >= 1000) {
            return rtrim(rtrim(number_format($value / 1000, 1, '.', ''), '0'), '.').' '.self::text('suffixes.km');
        }

        return trim($value.' '.($suffix === null ? '' : self::text("suffixes.{$suffix}")));
    }

    /**
     * Hour ranges such as "12-14,19-23" (hours 0–24). The only text setting
     * so far is driver_pay.peak_hours.
     */
    private function hourRangesField(string $name): TextInput
    {
        $hour = '(?:[01]?\\d|2[0-4])';

        return TextInput::make($name)->required()->maxLength(120)
            ->placeholder('12-14,19-23')
            ->extraInputAttributes(['dir' => 'ltr'])
            ->dehydrateStateUsing(fn (?string $state) => preg_replace('/\\s+/', '', (string) $state))
            ->regex("/^\\s*{$hour}\\s*-\\s*{$hour}\\s*(?:,\\s*{$hour}\\s*-\\s*{$hour}\\s*)*$/")
            ->validationMessages(['regex' => __('dispatch_admin.settings.peak_hours_invalid')]);
    }

    /**
     * One line of lang/{locale}/admin_automation.php. A path that names a
     * group of lines instead (a typo in a definition) shows the path, so the
     * gap is visible on the page rather than breaking it.
     */
    private static function text(string $path): string
    {
        $line = __("admin_automation.{$path}");

        return is_string($line) ? $line : "admin_automation.{$path}";
    }

    private function stateKey(string $key): string
    {
        return Str::replace('.', '__', $key);
    }

    private function cast(mixed $value, string $type): mixed
    {
        return match ($type) {
            'bool' => (bool) $value,
            'int' => (int) $value,
            'string' => preg_replace('/\\s+/', '', (string) $value),
            default => substr((string) $value, 0, 5),
        };
    }

    /**
     * @return array{0: SettingLevel, 1: int}
     */
    private function parseScope(): array
    {
        [$level, $id] = explode(':', (string) $this->scope) + [null, null];
        abort_unless(array_key_exists((string) $this->scope, $this->scopeOptions()), 403);

        return [SettingLevel::from((string) $level), (int) $id];
    }

    private function currentScope(): SettingScope
    {
        [$level, $id] = $this->parseScope();

        return $this->scopes[(string) $this->scope] ??= match ($level) {
            SettingLevel::Company => new SettingScope(companyId: $id),
            SettingLevel::Brand => new SettingScope(companyId: Brand::findOrFail($id)->company_id, brandId: $id),
            SettingLevel::Branch => (function () use ($id): SettingScope {
                $branch = Branch::findOrFail($id);

                return new SettingScope($branch->company_id, $branch->brand_id, $branch->id);
            })(),
            SettingLevel::Global => SettingScope::global(),
        };
    }

    private function parentScope(): SettingScope
    {
        $scope = $this->currentScope();

        return match (true) {
            $scope->branchId !== null => new SettingScope($scope->companyId, $scope->brandId),
            $scope->brandId !== null => new SettingScope($scope->companyId),
            default => SettingScope::global(),
        };
    }
}
