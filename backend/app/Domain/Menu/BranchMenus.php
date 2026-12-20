<?php

namespace App\Domain\Menu;

use App\Domain\Access\AccessRequests;
use App\Domain\Access\Enums\RequestStatus;
use App\Domain\Access\Enums\RequestType;
use App\Domain\Access\Models\AccessRequest;
use App\Domain\Branches\Models\Branch;
use App\Domain\Menu\Models\BranchProduct;
use App\Domain\Menu\Models\Category;
use App\Domain\Menu\Models\Option;
use App\Domain\Menu\Models\OptionGroup;
use App\Domain\Menu\Models\Product;
use App\Domain\Menu\Support\MenuCache;
use App\Domain\Orders\Enums\OrderType;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/**
 * Shared or own menu. Every branch starts on its brand's shared menu. Given
 * its own, it gets a copy of the shared menu (with its own prices and
 * switched-off dishes carried over) that its manager then edits freely.
 * Back on the shared menu, its own menu is kept, hidden, for next time.
 */
final class BranchMenus
{
    public const SHARED = 'shared';

    public const OWN = 'own';

    public function __construct(private readonly AccessRequests $requests, private readonly MenuCache $cache) {}

    /** The branch_id the branch's dishes carry: its own id, or null on the shared menu. */
    public static function menuOwner(Branch $branch): ?int
    {
        return $branch->menu_mode === self::OWN ? $branch->id : null;
    }

    /** Whether a dish is on this branch's menu. */
    public static function serves(Branch $branch, Product $product): bool
    {
        return $product->brand_id === $branch->brand_id && $product->branch_id === self::menuOwner($branch);
    }

    /** Whether a dish is offered for this kind of order (no list means all of them). */
    public static function offersFor(Product $product, ?OrderType $type): bool
    {
        return $type === null || $product->channels === null || $product->channels === []
            || in_array($type->value, $product->channels, true);
    }

    /** Whoever manages the brand switches a branch's menu at once. */
    public static function switchesAtOnce(?User $user, Branch $branch): bool
    {
        return $user !== null && Gate::forUser($user)->allows('update', $branch->brand);
    }

    /**
     * Gives the branch its own menu, or asks HQ for it. Returns the request when it waits.
     */
    public function makeOwn(User $user, Branch $branch, ?string $message = null): ?AccessRequest
    {
        if ($branch->menu_mode === self::OWN) {
            return null;
        }
        if (self::switchesAtOnce($user, $branch)) {
            $this->separate($branch);

            return null;
        }
        if (! Gate::forUser($user)->allows('update', $branch)) {
            throw new AuthorizationException;
        }
        // One request at a time: asking again while HQ decides changes nothing.
        $pending = self::pending($branch);
        if ($pending !== null) {
            return $pending;
        }

        return $this->requests->submit(
            $user,
            RequestType::OwnMenu,
            __('admin_access.menus.own_subject', ['branch' => $branch->localized('name')]),
            $message,
            branchId: $branch->id,
        );
    }

    /** The branch's request for its own menu that HQ has not decided yet. */
    public static function pending(Branch $branch): ?AccessRequest
    {
        return AccessRequest::query()
            ->where('branch_id', $branch->id)
            ->where('type', RequestType::OwnMenu->value)
            ->where('status', RequestStatus::Pending->value)
            ->latest('id')
            ->first();
    }

    /** Back to the brand's shared menu (its own is kept for later). */
    public function share(User $user, Branch $branch): void
    {
        if (! self::switchesAtOnce($user, $branch)) {
            throw new AuthorizationException;
        }
        $branch->forceFill(['menu_mode' => self::SHARED])->save();
        $this->cache->bump($branch->brand_id);
    }

    /**
     * Switches the branch to its own menu. The first time, it copies the
     * shared menu; after that it picks up the copy it already has.
     */
    public function separate(Branch $branch): void
    {
        DB::transaction(function () use ($branch): void {
            $hasOwn = Category::withoutGlobalScopes()->where('branch_id', $branch->id)->exists();
            if (! $hasOwn) {
                $this->copySharedMenu($branch);
            }
            $branch->forceFill(['menu_mode' => self::OWN])->save();
        });
        $this->cache->bump($branch->brand_id);
    }

    private function copySharedMenu(Branch $branch): void
    {
        $overrides = BranchProduct::withoutGlobalScopes()->where('branch_id', $branch->id)->get()->keyBy('product_id');
        $categories = Category::withoutGlobalScopes()
            ->where('brand_id', $branch->brand_id)->whereNull('branch_id')
            ->with(['products' => fn ($q) => $q->withoutGlobalScopes()->whereNull('branch_id')->with('optionGroups.options')])
            ->orderBy('sort')->get();

        foreach ($categories as $category) {
            $copy = $category->replicate();
            $copy->branch_id = $branch->id;
            $copy->save();

            foreach ($category->products as $product) {
                $override = $overrides->get($product->id);
                $dish = $product->replicate();
                $dish->category_id = $copy->id;
                $dish->branch_id = $branch->id;
                // The branch's own price and switched-off dishes carry over.
                $dish->base_price = $override->price_override ?? $product->base_price;
                $dish->is_active = $product->is_active && ($override === null || $override->is_available);
                $dish->save();

                foreach ($product->optionGroups as $group) {
                    /** @var OptionGroup $groupCopy */
                    $groupCopy = $group->replicate();
                    $groupCopy->product_id = $dish->id;
                    $groupCopy->save();
                    foreach ($group->options as $option) {
                        /** @var Option $optionCopy */
                        $optionCopy = $option->replicate();
                        $optionCopy->option_group_id = $groupCopy->id;
                        $optionCopy->save();
                    }
                }
            }
        }
    }
}
