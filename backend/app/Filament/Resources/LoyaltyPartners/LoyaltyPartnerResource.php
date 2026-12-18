<?php

namespace App\Filament\Resources\LoyaltyPartners;

use App\Domain\Branches\Models\Brand;
use App\Domain\Loyalty\Models\LoyaltyPartner;
use App\Domain\Marketing\Campaigns\MarketingAccess;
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

/**
 * Loyalty partners: the company's other systems (the drive-thru) that earn
 * and spend the same points by phone. HQ connects one, gives it the key and
 * the secret (shown once), and can rotate the secret or switch it off.
 */
class LoyaltyPartnerResource extends Resource
{
    protected static ?string $model = LoyaltyPartner::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedLink;

    protected static ?int $navigationSort = 7;

    protected static ?string $modelLabel = 'loyalty partner';

    protected static ?string $recordTitleAttribute = 'name';

    public static function getNavigationGroup(): string
    {
        return __('marketing.admin.nav.group');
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
            TextInput::make('name')->label('Name')->required()->maxLength(80)
                ->placeholder('Drive-thru')
                ->helperText('Customers see it in their points history: "Points earned at Drive-thru".'),
            Select::make('brand_id')->label('Points follow the rules of')->required()
                ->options(fn () => Brand::query()->where('company_id', self::user()->company_id ?? 0)->orderBy('sort')->pluck('name_en', 'id')->all())
                ->helperText('The brand whose points rate, redeem limits and tiers apply to this partner\'s orders.'),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')->label('Name')->weight('bold')->searchable(),
                TextColumn::make('brand.name_en')->label('Rules of'),
                TextColumn::make('key')->label('Partner key')->copyable()->fontFamily('mono')->size('sm'),
                TextColumn::make('last_used_at')->label('Last call')->since()->placeholder('Never'),
                ToggleColumn::make('is_active')->label('On'),
            ])
            ->recordActions([
                EditAction::make(),
                Action::make('rotate')
                    ->label('New secret')
                    ->icon(Heroicon::OutlinedKey)
                    ->color('gray')
                    ->requiresConfirmation()
                    ->modalDescription('The old secret stops working at once. Put the new one in the partner\'s settings straight away.')
                    ->action(function (LoyaltyPartner $record): void {
                        $secret = LoyaltyPartner::newSecret();
                        $record->forceFill(['secret' => $secret])->save();
                        self::showSecret($record, $secret);
                    }),
            ])
            ->emptyStateHeading('No partners yet')
            ->emptyStateDescription('Connect the drive-thru so its customers earn and spend the same points, by phone.');
    }

    /** The secret, once: a persistent notice with what to paste where. */
    public static function showSecret(LoyaltyPartner $partner, string $secret): void
    {
        Notification::make()
            ->title('Copy this secret now: it is not shown again')
            ->body("In the partner's Sufra points settings, paste:\n\nAddress: ".rtrim((string) config('app.url'), '/')."/api/v1/partners/loyalty\nPartner key: {$partner->key}\nSecret: {$secret}")
            ->warning()
            ->persistent()
            ->send();
    }

    public static function getPages(): array
    {
        return ['index' => ManageLoyaltyPartners::route('/')];
    }
}
