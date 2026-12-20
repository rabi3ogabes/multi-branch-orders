<?php

namespace App\Filament\Resources\Branches\Pages;

use App\Domain\Branches\Models\Branch;
use App\Domain\Branding\BranchLook;
use App\Domain\Menu\BranchMenus;
use App\Filament\Resources\AccessRequests\AccessRequestResource;
use App\Filament\Resources\Branches\BranchResource;
use App\Models\User;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Forms\Components\ColorPicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\Gate;

class EditBranch extends EditRecord
{
    protected static string $resource = BranchResource::class;

    protected function getHeaderActions(): array
    {
        return [
            ActionGroup::make([$this->ownMenuAction(), $this->menuRequestAction(), $this->sharedMenuAction()])
                ->label(fn (): string => __(match (true) {
                    $this->branch()->menu_mode === BranchMenus::OWN => 'admin_access.menus.mode_own',
                    BranchMenus::pending($this->branch()) !== null => 'admin_access.menus.mode_requested',
                    default => 'admin_access.menus.mode_shared',
                }))
                ->icon(Heroicon::OutlinedBookOpen)
                ->color('gray')
                ->button(),
            $this->lookAction(),
            DeleteAction::make(),
        ];
    }

    /**
     * The branch's own logo, cover, colours and tagline. Empty fields follow
     * the brand. A branch manager's change goes to HQ for approval.
     */
    public function lookAction(): Action
    {
        return Action::make('look')
            ->label(__('admin_access.look.action'))
            ->icon(Heroicon::OutlinedSwatch)
            ->color('gray')
            ->modalHeading(fn (): string => __('admin_access.look.heading', ['branch' => $this->branch()->localized('name')]))
            ->modalDescription(fn (): string => $this->lookHint())
            ->modalSubmitActionLabel(fn (): string => __($this->atOnce() ? 'admin_access.look.save' : 'admin_access.look.send'))
            ->modalWidth('3xl')
            // The first field that takes focus is a colour: focusing it would pop its picker
            // open over the form.
            ->modalAutofocus(false)
            ->visible(fn (): bool => Gate::allows('update', $this->branch()))
            ->fillForm(fn (): array => BranchLook::of($this->branch()))
            ->schema(fn (): array => [
                Grid::make(3)->schema([
                    FileUpload::make('logo_path')->label(__('admin_access.look.logo'))
                        ->helperText(__('admin_access.look.follows_brand'))
                        ->image()->imageEditor()->disk('public')->directory('branches')->maxSize(2048),
                    FileUpload::make('cover_path')->label(__('admin_access.look.cover'))
                        ->helperText(__('admin_access.look.cover_help'))
                        ->image()->imageEditor()->imageAspectRatio('16:9')->disk('public')->directory('branches/covers')->maxSize(4096)
                        ->columnSpan(2),
                ]),
                Section::make(__('admin_access.look.colours'))
                    ->description(__('admin_access.look.colours_help', [
                        // Isolated left-to-right, or Arabic shows "#C8102E" as "C8102E#".
                        'primary' => "\u{2066}".($this->branch()->brand->colors['primary'] ?? '—')."\u{2069}",
                    ]))
                    ->columns(2)
                    ->schema([
                        ColorPicker::make('colors.primary')->label(__('admin_access.look.primary')),
                        ColorPicker::make('colors.secondary')->label(__('admin_access.look.secondary')),
                    ]),
                Grid::make(2)->schema([
                    TextInput::make('tagline_en')->label(__('admin_access.look.tagline_en'))->maxLength(140)
                        ->placeholder($this->branch()->brand->tagline_en),
                    TextInput::make('tagline_ar')->label(__('admin_access.look.tagline_ar'))->maxLength(140)
                        ->placeholder($this->branch()->brand->tagline_ar)
                        ->extraInputAttributes(['dir' => 'rtl']),
                ]),
            ])
            ->action(function (array $data): void {
                $user = auth()->user();
                if (! $user instanceof User) {
                    return;
                }
                $request = app(BranchLook::class)->propose($user, $this->branch(), $data);
                $this->branch()->refresh();

                if ($request === null) {
                    Notification::make()->success()->title(__('admin_access.look.saved'))->send();

                    return;
                }
                Notification::make()->success()
                    ->title(__('admin_access.look.sent'))
                    ->body(__('admin_access.look.sent_hint'))
                    ->send();
            });
    }

    /** The brand menu copied to the branch to edit freely (a branch manager asks HQ). */
    public function ownMenuAction(): Action
    {
        return Action::make('ownMenu')
            ->label(fn (): string => __($this->menuAtOnce() ? 'admin_access.menus.action_own' : 'admin_access.menus.action_request_own'))
            ->icon(Heroicon::OutlinedDocumentDuplicate)
            ->modalHeading(fn (): string => __('admin_access.menus.own_heading', ['branch' => $this->branch()->localized('name')]))
            ->modalDescription(fn (): string => __($this->menuAtOnce() ? 'admin_access.menus.own_hint' : 'admin_access.menus.own_request_hint'))
            ->modalSubmitActionLabel(fn (): string => __($this->menuAtOnce() ? 'admin_access.menus.action_own' : 'admin_access.look.send'))
            ->schema(fn (): array => $this->menuAtOnce() ? [] : [
                Textarea::make('message')->label(__('admin_access.page.why'))->rows(3)->maxLength(2000),
            ])
            ->visible(fn (): bool => $this->branch()->menu_mode !== BranchMenus::OWN
                && Gate::allows('update', $this->branch())
                // A request already waits for HQ: the button says so instead.
                && ($this->menuAtOnce() || BranchMenus::pending($this->branch()) === null))
            ->action(function (array $data): void {
                $user = auth()->user();
                if (! $user instanceof User) {
                    return;
                }
                $request = app(BranchMenus::class)->makeOwn($user, $this->branch(), $data['message'] ?? null);
                $this->branch()->refresh();
                Notification::make()->success()
                    ->title($request === null
                        ? __('admin_access.menus.own_done', ['branch' => $this->branch()->localized('name')])
                        : __('admin_access.menus.requested'))
                    ->send();
            });
    }

    /** While HQ decides on the branch's own menu: where to follow the request. */
    public function menuRequestAction(): Action
    {
        return Action::make('menuRequest')
            ->label(__('admin_access.menus.pending_item'))
            ->icon(Heroicon::OutlinedClock)
            ->url(fn (): string => AccessRequestResource::getUrl('index'))
            ->visible(fn (): bool => $this->branch()->menu_mode !== BranchMenus::OWN
                && ! $this->menuAtOnce()
                && BranchMenus::pending($this->branch()) !== null);
    }

    public function sharedMenuAction(): Action
    {
        return Action::make('sharedMenu')
            ->label(__('admin_access.menus.action_share'))
            ->icon(Heroicon::OutlinedArrowUturnLeft)
            ->requiresConfirmation()
            ->modalHeading(fn (): string => __('admin_access.menus.share_heading', ['branch' => $this->branch()->localized('name')]))
            ->modalDescription(__('admin_access.menus.share_hint'))
            ->visible(fn (): bool => $this->branch()->menu_mode === BranchMenus::OWN && $this->menuAtOnce())
            ->action(function (): void {
                $user = auth()->user();
                if (! $user instanceof User) {
                    return;
                }
                app(BranchMenus::class)->share($user, $this->branch());
                $this->branch()->refresh();
                Notification::make()->success()
                    ->title(__('admin_access.menus.share_done', ['branch' => $this->branch()->localized('name')]))
                    ->send();
            });
    }

    private function menuAtOnce(): bool
    {
        $user = auth()->user();

        return $user instanceof User && BranchMenus::switchesAtOnce($user, $this->branch());
    }

    private function branch(): Branch
    {
        $record = $this->getRecord();
        if (! $record instanceof Branch) {
            abort(404);
        }

        return $record;
    }

    private function atOnce(): bool
    {
        $user = auth()->user();

        return $user instanceof User && BranchLook::appliesAtOnce($user, $this->branch());
    }

    private function lookHint(): string
    {
        if ($this->atOnce()) {
            return __('admin_access.look.hint_direct');
        }

        return app(BranchLook::class)->pendingFor($this->branch())->isNotEmpty()
            ? __('admin_access.look.hint_waiting')
            : __('admin_access.look.hint_request');
    }
}
