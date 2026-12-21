<?php

namespace App\Filament\Actions;

use App\Domain\Branches\Models\Branch;
use App\Domain\Branches\Models\Brand;
use App\Domain\Identity\Enums\Role;
use App\Domain\Identity\Impersonation\Impersonation;
use App\Models\User;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Forms\Components\Select;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Livewire\Component;

/**
 * "Sign in as" on the users, brands and branches lists. HQ admins only:
 * the rules live in Impersonation, so the button shows exactly when the
 * service would agree.
 */
final class SignInAsAction
{
    /** On a user row: sign in as that user. */
    public static function forUser(): Action
    {
        return self::base()
            ->visible(fn (User $record): bool => self::service()->canImpersonate(self::actor(), $record))
            ->modalDescription(fn (User $record): string => __('admin_impersonation.confirm', ['name' => $record->name]))
            ->action(fn (User $record, Component $livewire) => self::signIn($record, $livewire));
    }

    /** On a brand row: sign in as one of its brand managers. */
    public static function forBrand(): Action
    {
        return self::base()
            ->visible(fn (Brand $record): bool => self::candidates(self::brandManagers($record))->isNotEmpty())
            ->modalDescription(__('admin_impersonation.pick_brand'))
            ->schema(fn (Brand $record): array => [self::picker(self::candidates(self::brandManagers($record)))])
            ->action(fn (array $data, Brand $record, Component $livewire) => self::signInPicked($data, self::brandManagers($record), $livewire));
    }

    /** On a branch row: sign in as one of its branch managers. */
    public static function forBranch(): Action
    {
        return self::base()
            ->visible(fn (Branch $record): bool => self::candidates(self::branchManagers($record))->isNotEmpty())
            ->modalDescription(__('admin_impersonation.pick_branch'))
            ->schema(fn (Branch $record): array => [self::picker(self::candidates(self::branchManagers($record)))])
            ->action(fn (array $data, Branch $record, Component $livewire) => self::signInPicked($data, self::branchManagers($record), $livewire));
    }

    private static function base(): Action
    {
        return Action::make('signInAs')
            ->label(__('admin_impersonation.action'))
            ->icon(Heroicon::OutlinedArrowRightEndOnRectangle)
            ->color('gray')
            ->requiresConfirmation()
            ->modalIcon(Heroicon::OutlinedEye)
            ->modalHeading(__('admin_impersonation.action'))
            ->modalSubmitActionLabel(__('admin_impersonation.submit'));
    }

    /** @param  Collection<int, User>  $candidates */
    private static function picker(Collection $candidates): Select
    {
        return Select::make('user_id')
            ->label(__('admin_impersonation.account'))
            ->options($candidates->mapWithKeys(fn (User $user) => [$user->id => $user->name]))
            ->default($candidates->first()?->id)
            ->required()
            ->native(false);
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  Builder<User>  $pool
     */
    private static function signInPicked(array $data, Builder $pool, Component $livewire): void
    {
        // Picked from the brand's or branch's own managers, never any id sent in.
        $target = $pool->whereKey($data['user_id'] ?? null)->first();
        if ($target instanceof User) {
            self::signIn($target, $livewire);
        }
    }

    private static function signIn(User $target, Component $livewire): void
    {
        $actor = self::actor();
        if ($actor === null) {
            return;
        }

        self::service()->start($actor, $target);
        $livewire->redirect(Filament::getUrl() ?? url('/admin'));
    }

    /** @return Builder<User> */
    private static function brandManagers(Brand $brand): Builder
    {
        return User::query()
            ->whereHas('managedBrands', fn (Builder $query) => $query->whereKey($brand->id))
            ->role(Role::BrandManager->value);
    }

    /** @return Builder<User> */
    private static function branchManagers(Branch $branch): Builder
    {
        return User::query()
            ->whereHas('branches', fn (Builder $query) => $query
                ->whereKey($branch->id)
                ->where('branch_user.role', Role::BranchManager->value))
            ->role(Role::BranchManager->value);
    }

    /**
     * @param  Builder<User>  $pool
     * @return Collection<int, User>
     */
    private static function candidates(Builder $pool): Collection
    {
        $actor = self::actor();
        if ($actor === null || ! $actor->isHqAdmin()) {
            return new Collection;
        }

        return $pool->orderBy('name')->get()
            ->filter(fn (User $user) => self::service()->canImpersonate($actor, $user))
            ->values();
    }

    private static function actor(): ?User
    {
        $user = Filament::auth()->user();

        return $user instanceof User ? $user : null;
    }

    private static function service(): Impersonation
    {
        return app(Impersonation::class);
    }
}
