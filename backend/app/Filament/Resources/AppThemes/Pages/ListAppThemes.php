<?php

namespace App\Filament\Resources\AppThemes\Pages;

use App\Domain\Branding\AppIcon;
use App\Domain\Branding\EverydayLook;
use App\Domain\Seo\BrandTheme;
use App\Filament\Resources\AppThemes\AppThemeResource;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Forms\Components\ColorPicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Html;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\HtmlString;

class ListAppThemes extends ListRecords
{
    protected static string $resource = AppThemeResource::class;

    public function getSubheading(): string
    {
        return __('admin_themes.subheading');
    }

    protected function getHeaderActions(): array
    {
        return [
            self::everydayLookAction(),
            Action::make('planYear')
                ->label(__('admin_themes.plan_year.action'))
                ->icon(Heroicon::OutlinedCalendarDays)
                ->color('gray')
                ->requiresConfirmation()
                ->modalDescription(__('admin_themes.plan_year.description'))
                ->action(function (): void {
                    $added = AppThemeResource::planYear();
                    Notification::make()
                        ->title($added === 0 ? __('admin_themes.plan_year.none') : __('admin_themes.plan_year.added', ['count' => $added]))
                        ->success()->send();
                }),
            CreateAction::make(),
        ];
    }

    /** HQ picks the colours the app wears outside events. */
    public static function everydayLookAction(): Action
    {
        return Action::make('everydayLook')
            ->label(__('branding.look.action'))
            ->icon(Heroicon::OutlinedSwatch)
            ->color('gray')
            ->modalHeading(__('branding.look.heading'))
            ->modalDescription(__('branding.look.description'))
            ->modalWidth('3xl')
            ->fillForm(function (): array {
                $look = app(EverydayLook::class);

                return ['palette' => $look->palette(), ...$look->colors(), 'branded_refresh' => $look->brandedRefresh()];
            })
            ->schema([
                Grid::make(['default' => 1, 'md' => 2])->schema([
                    Grid::make(1)->schema([
                        Select::make('palette')->label(__('branding.look.palette'))
                            ->helperText(__('branding.look.palette_help'))
                            ->options(EverydayLook::paletteOptions())->required()->live()
                            ->afterStateUpdated(function (?string $state, Set $set): void {
                                [$primary, $accent] = EverydayLook::PALETTES[$state] ?? [null, null];
                                if ($primary !== null) {
                                    $set('primary', $primary);
                                    $set('accent', $accent);
                                }
                            }),
                        ColorPicker::make('primary')->label(__('branding.look.primary'))
                            ->helperText(__('branding.look.primary_help'))
                            ->required()->live()->regex('/^#[0-9a-fA-F]{6}$/')
                            ->afterStateUpdated(fn (Set $set) => $set('palette', 'custom'))
                            ->rule(fn () => function (string $attribute, mixed $value, \Closure $fail): void {
                                if ((new BrandTheme(['primary' => (string) $value]))->onPrimary !== '#FFFFFF') {
                                    $fail(__('branding.look.contrast'));
                                }
                            }),
                        ColorPicker::make('accent')->label(__('branding.look.accent'))
                            ->helperText(__('branding.look.accent_help'))
                            ->required()->live()->regex('/^#[0-9a-fA-F]{6}$/')
                            ->afterStateUpdated(fn (Set $set) => $set('palette', 'custom')),
                    ]),
                    Html::make(fn (Get $get) => new HtmlString(view('filament.app-theme.preview', [
                        'primary' => EverydayLook::hex($get('primary'), EverydayLook::PALETTES['maroon_gold'][0]),
                        'accent' => EverydayLook::hex($get('accent'), EverydayLook::PALETTES['maroon_gold'][1]),
                        'headline' => __('branding.look.heading'),
                        'headlineAr' => '',
                        'icon' => asset(AppIcon::Default->preview()),
                    ])->render())),
                ]),
                Toggle::make('branded_refresh')->label(__('branding.look.refresh'))
                    ->helperText(__('branding.look.refresh_help'))
                    ->onColor('primary')->default(true),
            ])
            ->extraModalFooterActions(fn (Action $action): array => [
                $action->makeModalSubmitAction('reset', ['reset' => true])
                    ->label(__('branding.look.reset'))->color('gray'),
            ])
            ->action(function (array $data, array $arguments): void {
                $look = app(EverydayLook::class);
                $look->setBrandedRefresh((bool) ($data['branded_refresh'] ?? true));
                if ($arguments['reset'] ?? false) {
                    $look->reset();
                    Notification::make()->title(__('branding.look.reset_done'))->success()->send();

                    return;
                }
                $look->save((string) $data['primary'], (string) $data['accent']);
                Notification::make()->title(__('branding.look.saved'))->body(__('branding.look.saved_body'))->success()->send();
            });
    }
}
