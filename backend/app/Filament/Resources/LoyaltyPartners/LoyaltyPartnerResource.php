<?php

namespace App\Filament\Resources\LoyaltyPartners;

use App\Domain\Branches\Models\Brand;
use App\Domain\Loyalty\Models\LoyaltyPartner;
use App\Domain\Marketing\Campaigns\MarketingAccess;
use App\Filament\Navigation\AdminNavigationGroup;
use App\Filament\Resources\LoyaltyPartners\Pages\ManageLoyaltyPartners;
use App\Models\User;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ToggleColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

/**
 * Loyalty partners: the company's other systems (the drive-thru) that earn
 * and spend the same points by phone. HQ connects one, gives it the key and
 * the secret (shown once), and can rotate the secret or switch it off.
 */
class LoyaltyPartnerResource extends Resource
{
    protected static string|UnitEnum|null $navigationGroup = AdminNavigationGroup::Loyalty;

    protected static ?string $model = LoyaltyPartner::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedLink;

    protected static ?int $navigationSort = 7;

    protected static ?string $recordTitleAttribute = 'name';

    public static function getNavigationLabel(): string
    {
        return __('loyalty.partners.admin.nav');
    }

    public static function getModelLabel(): string
    {
        return __('loyalty.partners.admin.model');
    }

    public static function getPluralModelLabel(): string
    {
        return __('loyalty.partners.admin.nav');
    }

    private static function t(string $key): string
    {
        return __('loyalty.partners.admin.'.$key);
    }

    public static function user(): ?User
    {
        $user = auth()->user();

        return $user instanceof User ? $user : null;
    }

    public static function canViewAny(): bool
    {
        $user = self::user();

        return $user !== null && MarketingAccess::isHq($user);
    }

    /** @return Builder<LoyaltyPartner> */
    public static function getEloquentQuery(): Builder
    {
        return LoyaltyPartner::query()->where('company_id', self::user()->company_id ?? 0);
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('name')->label(self::t('name'))->required()->maxLength(80)
                ->placeholder(self::t('name_placeholder'))
                ->helperText(self::t('name_helper')),
            Select::make('brand_id')->label(self::t('brand'))->required()
                ->options(fn () => Brand::query()->where('company_id', self::user()->company_id ?? 0)->orderBy('sort')->pluck('name_en', 'id')->all())
                ->helperText(self::t('brand_helper')),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')->label(self::t('name'))->weight('bold')->searchable(),
                TextColumn::make('brand.name_en')->label(self::t('rules_of')),
                TextColumn::make('key')->label(self::t('key'))->copyable()->fontFamily('mono')->size('sm'),
                TextColumn::make('last_used_at')->label(self::t('last_used'))->since()->placeholder(self::t('never')),
                ToggleColumn::make('is_active')->label(self::t('active')),
            ])
            ->recordActions([
                EditAction::make(),
                Action::make('rotate')
                    ->label(self::t('rotate'))
                    ->icon(Heroicon::OutlinedKey)
                    ->color('gray')
                    ->requiresConfirmation()
                    ->modalDescription(self::t('rotate_body'))
                    ->action(function (LoyaltyPartner $record): void {
                        $secret = LoyaltyPartner::newSecret();
                        $record->forceFill(['secret' => $secret])->save();
                        self::showSecret($record, $secret);
                    }),
            ])
            ->emptyStateHeading(self::t('empty'))
            ->emptyStateDescription(self::t('empty_body'));
    }

    /** The secret, once: a persistent notice with what to paste where. */
    public static function showSecret(LoyaltyPartner $partner, string $secret): void
    {
        Notification::make()
            ->title(self::t('secret_title'))
            ->body(__('loyalty.partners.admin.secret_body', [
                'url' => rtrim((string) config('app.url'), '/').'/api/v1/partners/loyalty',
                'key' => $partner->key,
                'secret' => $secret,
            ]))
            ->warning()
            ->persistent()
            ->send();
    }

    public static function getPages(): array
    {
        return ['index' => ManageLoyaltyPartners::route('/')];
    }
}
