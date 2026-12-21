<?php

namespace App\Filament\Pages;

use App\Domain\Access\AccessRequests;
use App\Domain\Access\Capabilities;
use App\Domain\Access\Capability;
use App\Domain\Access\Enums\RequestType;
use App\Domain\Access\Models\AccessRequest;
use App\Domain\Branches\Models\Branch;
use App\Domain\Branches\Models\Brand;
use App\Domain\Identity\Enums\Role;
use App\Filament\Navigation\AdminNavigationGroup;
use App\Filament\Resources\AccessRequests\AccessRequestResource;
use App\Models\User;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Collection;
use Livewire\Attributes\Locked;
use UnitEnum;

/**
 * Every admin account's own page: its role and where it applies, the areas
 * it can use, the ones it can ask HQ for, and its requests with HQ's answers.
 */
class MyAccess extends Page
{
    protected static string|UnitEnum|null $navigationGroup = AdminNavigationGroup::Settings;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedIdentification;

    protected static ?int $navigationSort = -10;

    protected static ?string $slug = 'my-access';

    protected string $view = 'filament.pages.my-access';

    /**
     * Opened in the admin's side panel (?panel=1): the page alone, without
     * the menu and top bar around it. See js/sufra/admin-nav.js.
     */
    #[Locked]
    public bool $inPanel = false;

    public function mount(): void
    {
        $this->inPanel = request()->query('panel') === '1';
    }

    public function getLayout(): string
    {
        return $this->inPanel ? 'filament-panels::components.layout.base' : parent::getLayout();
    }

    public static function getNavigationLabel(): string
    {
        return __('admin_access.page.nav');
    }

    public function getTitle(): string
    {
        return __('admin_access.page.title');
    }

    public static function canAccess(): bool
    {
        return self::user()?->hasAnyRole(Role::panelRoles()) ?? false;
    }

    public static function user(): ?User
    {
        $user = auth()->user();

        return $user instanceof User ? $user : null;
    }

    public function isHq(): bool
    {
        return self::user()?->hasRole(Role::HqAdmin->value) ?? false;
    }

    /** The account's highest panel role. */
    public function role(): ?Role
    {
        $user = self::user();
        foreach ([Role::HqAdmin, Role::BrandManager, Role::BranchManager] as $role) {
            if ($user?->hasRole($role->value)) {
                return $role;
            }
        }

        return null;
    }

    /**
     * Where the role applies: brand names, then branch names.
     *
     * @return array{brands: list<string>, branches: list<string>}
     */
    public function scope(): array
    {
        $user = self::user();
        if ($user === null || $this->isHq()) {
            return ['brands' => [], 'branches' => []];
        }

        return [
            'brands' => array_values($user->managedBrands()->get()->map(fn (Brand $b): string => $b->localized('name'))->all()),
            'branches' => array_values($user->branches()->with('brand')->get()
                ->map(fn (Branch $b): string => $b->brand->localized('name').' · '.$b->localized('name'))->all()),
        ];
    }

    /**
     * Sidebar sections with their areas, split into what the account can use
     * and what it can ask HQ for.
     *
     * @return list<array{label: string, can: list<Capability>, ask: list<Capability>}>
     */
    public function sections(): array
    {
        $sections = [];
        foreach (Capabilities::grouped() as $group => $capabilities) {
            $can = array_values(array_filter($capabilities, fn (Capability $c): bool => $c->available()));
            $ask = array_values(array_filter($capabilities, fn (Capability $c): bool => ! $c->available() && $c->requestable));
            if ($can === [] && $ask === []) {
                continue;
            }
            $sections[] = [
                'label' => constant(AdminNavigationGroup::class.'::'.$group)->getLabel(),
                'can' => $can,
                'ask' => $ask,
            ];
        }

        return $sections;
    }

    /** @return Collection<int, AccessRequest> */
    public function requests(): Collection
    {
        return AccessRequests::visibleTo(self::user())
            ->where('user_id', self::user()?->id)
            ->with(['brand', 'branch', 'decider'])
            ->latest()
            ->limit(8)
            ->get();
    }

    public function pendingForHq(): int
    {
        return $this->isHq() ? AccessRequests::pendingCount(self::user()) : 0;
    }

    public function requestsUrl(): string
    {
        return AccessRequestResource::getUrl('index');
    }

    /** "Ask HQ" for one area; the area's key comes in the arguments. */
    public function askAction(): Action
    {
        return Action::make('ask')
            ->label(__('admin_access.page.ask'))
            ->icon(Heroicon::OutlinedPaperAirplane)
            ->link()
            ->modalHeading(fn (array $arguments): string => __('admin_access.page.ask_heading', [
                'area' => Capabilities::find((string) ($arguments['capability'] ?? ''))?->label() ?? '',
            ]))
            ->modalSubmitActionLabel(__('admin_access.page.send'))
            ->schema(fn (): array => [
                ...$this->scopeField(),
                Textarea::make('message')
                    ->label(__('admin_access.page.why'))
                    ->placeholder(__('admin_access.page.why_placeholder'))
                    ->rows(3)
                    ->maxLength(2000),
            ])
            ->action(function (array $data, array $arguments): void {
                $capability = Capabilities::find((string) ($arguments['capability'] ?? ''));
                $user = self::user();
                if ($capability === null || $user === null) {
                    return;
                }
                app(AccessRequests::class)->submit(
                    $user,
                    RequestType::Access,
                    __('admin_access.page.access_subject', ['area' => $capability->label()]),
                    $data['message'] ?? null,
                    capability: $capability->key,
                    branchId: $this->branchFrom($data),
                    brandId: $this->brandFrom($data),
                );
                $this->sent();
            });
    }

    /** A request in the account's own words. */
    public function requestOtherAction(): Action
    {
        return Action::make('requestOther')
            ->label(__('admin_access.page.other'))
            ->icon(Heroicon::OutlinedChatBubbleLeftEllipsis)
            ->modalHeading(__('admin_access.page.other_heading'))
            ->modalDescription(__('admin_access.page.other_hint'))
            ->modalSubmitActionLabel(__('admin_access.page.send'))
            ->visible(fn (): bool => ! $this->isHq())
            ->schema(fn (): array => [
                TextInput::make('subject')
                    ->label(__('admin_access.page.subject'))
                    ->placeholder(__('admin_access.page.subject_placeholder'))
                    ->required()
                    ->maxLength(160),
                ...$this->scopeField(),
                Textarea::make('message')->label(__('admin_access.page.details'))->rows(4)->maxLength(2000),
            ])
            ->action(function (array $data): void {
                $user = self::user();
                if ($user === null) {
                    return;
                }
                app(AccessRequests::class)->submit(
                    $user,
                    RequestType::Feature,
                    (string) $data['subject'],
                    $data['message'] ?? null,
                    branchId: $this->branchFrom($data),
                    brandId: $this->brandFrom($data),
                );
                $this->sent();
            });
    }

    protected function getHeaderActions(): array
    {
        return [$this->requestOtherAction()];
    }

    /**
     * "For": one of the account's brands or branches, when it has more than one.
     *
     * @return list<Select>
     */
    private function scopeField(): array
    {
        $options = $this->scopeOptions();
        if (count($options) <= 1) {
            return [];
        }

        return [
            Select::make('for')
                ->label(__('admin_access.page.for'))
                ->options($options)
                ->placeholder(__('admin_access.page.for_all')),
        ];
    }

    /** @return array<string, string> "brand:1" / "branch:3" => name */
    private function scopeOptions(): array
    {
        $user = self::user();
        if ($user === null || $this->isHq()) {
            return [];
        }
        $options = [];
        foreach ($user->managedBrands()->get() as $brand) {
            $options['brand:'.$brand->id] = $brand->localized('name');
        }
        foreach ($user->branches()->with('brand')->get() as $branch) {
            $options['branch:'.$branch->id] = $branch->brand->localized('name').' · '.$branch->localized('name');
        }

        return $options;
    }

    /** @param  array<string, mixed>  $data */
    private function branchFrom(array $data): ?int
    {
        $options = $this->scopeOptions();
        $for = (string) ($data['for'] ?? '');
        if ($for === '' && count($options) === 1) {
            $for = (string) array_key_first($options);
        }

        return str_starts_with($for, 'branch:') ? (int) substr($for, 7) : null;
    }

    /** @param  array<string, mixed>  $data */
    private function brandFrom(array $data): ?int
    {
        $options = $this->scopeOptions();
        $for = (string) ($data['for'] ?? '');
        if ($for === '' && count($options) === 1) {
            $for = (string) array_key_first($options);
        }

        return str_starts_with($for, 'brand:') ? (int) substr($for, 6) : null;
    }

    private function sent(): void
    {
        Notification::make()
            ->success()
            ->title(__('admin_access.page.sent'))
            ->body(__('admin_access.page.sent_hint'))
            ->send();
    }
}
