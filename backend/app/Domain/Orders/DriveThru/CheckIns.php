<?php

namespace App\Domain\Orders\DriveThru;

use App\Domain\Branches\Models\Branch;
use App\Domain\Orders\Enums\OrderType;
use App\Domain\Orders\Events\CustomerCheckedIn;
use App\Domain\Orders\Models\Order;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

/**
 * The drive-thru customer's two signals: "I'm on my way" and "I'm here"
 * (with the lane they pulled into). Each is recorded once; saying "I'm here"
 * again only moves the lane.
 */
final class CheckIns
{
    public function onTheWay(Order $order): Order
    {
        return $this->record($order, function (Order $locked): bool {
            if ($locked->customer_on_way_at !== null || $locked->customer_arrived_at !== null) {
                return false;
            }
            $locked->customer_on_way_at = CarbonImmutable::now();

            return true;
        }, CustomerCheckedIn::ON_THE_WAY);
    }

    public function arrived(Order $order, ?int $lane): Order
    {
        self::ensureDriveThru($order);
        $branch = Branch::withoutGlobalScopes()->findOrFail($order->branch_id);
        $lanes = count($branch->laneNames());
        if ($lane !== null && ($lane < 1 || $lane > max(1, $lanes))) {
            throw ValidationException::withMessages(['lane' => __('orders.drive_thru.no_such_lane')]);
        }
        if ($lane === null && $lanes > 1) {
            throw ValidationException::withMessages(['lane' => __('orders.drive_thru.pick_lane')]);
        }

        return $this->record($order, function (Order $locked) use ($lane, $lanes): bool {
            $newLane = $lane ?? ($lanes === 1 ? 1 : null);
            if ($locked->customer_arrived_at !== null && $locked->lane === $newLane) {
                return false;
            }
            $locked->customer_arrived_at ??= CarbonImmutable::now();
            $locked->lane = $newLane;

            return true;
        }, CustomerCheckedIn::ARRIVED);
    }

    private static function ensureDriveThru(Order $order): void
    {
        if ($order->type !== OrderType::DriveThru) {
            throw new ConflictHttpException(__('orders.drive_thru.not_drive_thru'));
        }
    }

    /** @param  callable(Order): bool  $change */
    private function record(Order $order, callable $change, string $kind): Order
    {
        self::ensureDriveThru($order);

        return DB::transaction(function () use ($order, $change, $kind): Order {
            $locked = Order::withoutGlobalScopes()->lockForUpdate()->findOrFail($order->id);
            if ($locked->status->isFinal()) {
                throw new ConflictHttpException(__('orders.drive_thru.order_closed'));
            }
            if ($change($locked)) {
                $locked->save();
                CustomerCheckedIn::dispatch($locked, $kind);
            }

            return $locked;
        });
    }
}
