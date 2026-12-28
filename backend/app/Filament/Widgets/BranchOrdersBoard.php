<?php

namespace App\Filament\Widgets;

use App\Domain\Analytics\ControlTower\ControlTowerAccess;
use App\Domain\Branches\Models\Branch;
use App\Domain\Identity\Enums\Role;
use App\Domain\Orders\Board\BranchBoard;
use App\Domain\Orders\Board\ManualStatus;
use App\Domain\Orders\Board\OrderMoves;
use App\Domain\Orders\Board\OrderSheet;
use App\Domain\Orders\Models\Order;
use App\Domain\Orders\TransitionDenied;
use App\Models\User;
use Carbon\CarbonImmutable;
use Closure;
use Filament\Notifications\Notification;
use Filament\Widgets\Widget;
use Illuminate\Auth\Access\AuthorizationException;
use InvalidArgumentException;
use Livewire\Attributes\Url;
use Throwable;

/**
 * A branch's own dashboard: its name and open or closed state, today's
 * numbers, and a live board of every order in its status group (new,
 * accepted, preparing, ready, out for delivery, then delivered and
 * cancelled today). Late orders stand out; a press on an order opens its
 * sheet. Re-reads every 10 seconds.
 *
 * A branch manager sees their branch (a picker when they run several);
 * HQ and brand managers pick any branch they look after. The branch,
 * filter and type live in the address, so a board can be bookmarked.
 *
 * The order sheet carries the kitchen's buttons (accept, reject, move on a
 * step, cancel), under the same rules as the restaurant app. HQ, brand and
 * branch managers can also set any later status by hand, or take a wrong
 * press back (ManualStatus).
 */
class BranchOrdersBoard extends Widget
{
    protected static ?int $sort = -20;

    protected static bool $isLazy = false;

    protected string $view = 'filament.widgets.branch-orders-board';

    protected int|string|array $columnSpan = 'full';

    /** Filters besides the status groups. */
    public const FILTERS = ['board', 'late'];

    #[Url(as: 'branch')]
    public ?int $branchId = null;

    /** "board" (every live group), "late", or one status group. */
    #[Url(as: 'show')]
    public string $filter = 'board';

    /** "all" or one order type. */
    #[Url(as: 'type')]
    public string $type = 'all';

    /** The order whose sheet is open. */
    public ?int $openOrderId = null;

    /** @var array<string, array<int, string>>|null read once per request */
    private ?array $branchesMemo = null;

    public static function canView(): bool
    {
        return app(ControlTowerAccess::class)->canView(self::user());
    }

    /**
     * Runs branches, not brands or the company: their home dashboard is
     * their branch's board.
     */
    public static function isBranchViewer(User $user): bool
    {
        return ! $user->isHqAdmin()
            && ! $user->hasRole(Role::BrandManager->value)
            && $user->hasAnyRole([Role::BranchManager->value, Role::BranchStaff->value]);
    }

    public function mount(): void
    {
        $this->normalise();
    }

    public function updated(): void
    {
        $this->normalise();
    }

    public function setFilter(string $filter): void
    {
        $this->filter = $filter;
        $this->normalise();
    }

    public function setType(string $type): void
    {
        $this->type = $type;
        $this->normalise();
    }

    public function openOrder(int $orderId): void
    {
        $branch = $this->branch();
        $exists = $branch !== null && Order::withoutGlobalScopes()->whereKey($orderId)->where('branch_id', $branch->id)->exists();
        if (! $exists) {
            return;
        }

        $this->openOrderId = $orderId;
        $this->dispatch('open-modal', id: 'branch-board-order');
    }

    /**
     * Moves the open order: accept (with prep minutes), reject or cancel
     * (with a reason), or one step on. The sheet stays open on the result.
     */
    public function moveOrder(string $to, ?string $reason = null, ?int $prepMinutes = null): void
    {
        $this->change(
            fn (Order $order, User $user) => app(OrderMoves::class)->move($order, $user, $to, $reason, $prepMinutes),
            fn (Order $order): string => OrderMoves::doneMessage($order, $to),
        );
    }

    /**
     * A manager sets the open order's status by hand. [$seen] is the status
     * on their screen: an order that moved on meanwhile is left as it is.
     */
    public function setStatus(string $to, string $seen, ?string $reason = null, ?int $prepMinutes = null): void
    {
        $this->change(
            fn (Order $order, User $user) => app(ManualStatus::class)->set($order, $user, $seen, $to, $reason, $prepMinutes),
            fn (Order $order): string => ManualStatus::doneMessage($order),
        );
    }

    /**
     * Runs a change on the open order and says how it went.
     *
     * @param  Closure(Order, User): Order  $change
     * @param  Closure(Order): string  $done
     */
    private function change(Closure $change, Closure $done): void
    {
        $user = self::user();
        $order = $this->openedOrder();
        if ($user === null || $order === null) {
            return;
        }

        try {
            $change($order, $user);
        } catch (AuthorizationException) {
            Notification::make()->title(BranchBoard::say('branch_board.actions.not_allowed'))->danger()->send();

            return;
        } catch (TransitionDenied|InvalidArgumentException) {
            Notification::make()
                ->title(BranchBoard::say('branch_board.actions.moved_on', ['code' => $order->code]))
                ->body(BranchBoard::say('branch_board.actions.moved_on_body', ['status' => $order->refresh()->statusLabel()]))
                ->warning()
                ->send();

            return;
        } catch (Throwable $e) {
            report($e);
            Notification::make()->title(BranchBoard::say('branch_board.actions.failed'))->danger()->send();

            return;
        }

        Notification::make()->title($done($order))->success()->send();
    }

    /** The order whose sheet is open, when it is this branch's. */
    private function openedOrder(): ?Order
    {
        $branch = $this->branch();

        return $branch === null || $this->openOrderId === null
            ? null
            : Order::withoutGlobalScopes()->where('branch_id', $branch->id)->find($this->openOrderId);
    }

    /**
     * Branches this viewer looks after, grouped by brand: brand => [id => name].
     *
     * @return array<string, array<int, string>>
     */
    public function branches(): array
    {
        if ($this->branchesMemo !== null) {
            return $this->branchesMemo;
        }
        $user = self::user();
        if ($user === null) {
            return [];
        }
        $ids = app(ControlTowerAccess::class)->scope($user)->branchIds;

        $grouped = [];
        Branch::withoutGlobalScopes()
            ->with('brand')
            ->whereIn('id', $ids)
            ->where('is_active', true)
            ->get()
            ->sortBy(fn (Branch $b): string => sprintf('%05d-%s-%s', $b->brand->sort ?? 0, $b->brand->localized('name'), $b->localized('name')))
            ->each(function (Branch $b) use (&$grouped): void {
                $grouped[$b->brand->localized('name')][$b->id] = $b->localized('name');
            });

        return $this->branchesMemo = $grouped;
    }

    public function branch(): ?Branch
    {
        if ($this->branchId === null || ! in_array($this->branchId, $this->branchIds(), true)) {
            return null;
        }

        return Branch::withoutGlobalScopes()->with(['brand', 'company'])->find($this->branchId);
    }

    /** @return array<string, mixed>|null */
    public function sheet(): ?array
    {
        $branch = $this->branch();
        $order = $this->openedOrder();
        if ($branch === null || $order === null) {
            return null;
        }

        return [
            ...OrderSheet::for($order, $branch->timezone),
            'actions' => app(OrderMoves::class)->options($order, self::user()),
            'manual' => app(ManualStatus::class)->options($order, self::user()),
        ];
    }

    /** @return array<string, mixed> */
    protected function getViewData(): array
    {
        $branch = $this->branch();

        return [
            'branch' => $branch,
            'branches' => $this->branches(),
            'board' => $branch === null ? null : app(BranchBoard::class)->build($branch, $this->type === 'all' ? null : $this->type),
            'sheet' => $this->sheet(),
            'clock' => $branch === null ? null : CarbonImmutable::now($branch->timezone)->settings(['locale' => app()->getLocale()]),
        ];
    }

    /** @return list<int> */
    private function branchIds(): array
    {
        $ids = [];
        foreach ($this->branches() as $branches) {
            foreach (array_keys($branches) as $id) {
                $ids[] = $id;
            }
        }

        return $ids;
    }

    /** Keeps the branch, filter and type to values this viewer may use. */
    private function normalise(): void
    {
        $ids = $this->branchIds();
        if ($this->branchId === null || ! in_array((int) $this->branchId, $ids, true)) {
            $this->branchId = $ids[0] ?? null;
        }
        $this->branchId = $this->branchId === null ? null : (int) $this->branchId;

        if (! in_array($this->filter, [...self::FILTERS, ...array_keys(BranchBoard::GROUPS)], true)) {
            $this->filter = 'board';
        }
        if ($this->type !== 'all' && ! in_array($this->type, BranchBoard::TYPES, true)) {
            $this->type = 'all';
        }
    }

    private static function user(): ?User
    {
        $user = auth()->user();

        return $user instanceof User ? $user : null;
    }
}
