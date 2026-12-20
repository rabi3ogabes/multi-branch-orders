<?php

namespace App\Filament\Resources\Branches\Pages;

use App\Domain\Branches\Models\Branch;
use App\Domain\Branding\BranchLook;
use App\Filament\Resources\Branches\BranchResource;
use App\Models\User;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Forms\Components\ColorPicker;
use Filament\Forms\Components\FileUpload;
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
                        'primary' => $this->branch()->brand->colors['primary'] ?? '—',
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
