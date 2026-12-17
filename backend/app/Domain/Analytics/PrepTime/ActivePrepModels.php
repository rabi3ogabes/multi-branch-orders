<?php

namespace App\Domain\Analytics\PrepTime;

use App\Domain\Analytics\PrepTime\Models\PrepTimeModel;
use Illuminate\Contracts\Cache\Repository as Cache;

/**
 * Each branch's active v2 model, cached so predicting on hot paths
 * (checkout quotes, accept) costs one cache read. The trainer forgets a
 * branch's entry whenever it trains it.
 */
final class ActivePrepModels
{
    public const TTL_SECONDS = 6 * 3600;

    public function __construct(private readonly Cache $cache) {}

    public function for(int $branchId): ?PrepModelSnapshot
    {
        /** @var array{model: array{id: int, version: int, intercept: float, coefficients: array<string, float>}|null} $payload */
        $payload = $this->cache->remember(self::key($branchId), self::TTL_SECONDS, function () use ($branchId): array {
            $model = PrepTimeModel::query()
                ->where('branch_id', $branchId)
                ->where('active', true)
                ->latest('id')
                ->first();

            return ['model' => $model?->snapshot()?->toArray()];
        });

        return $payload['model'] === null ? null : PrepModelSnapshot::fromArray($payload['model']);
    }

    public function forget(int $branchId): void
    {
        $this->cache->forget(self::key($branchId));
    }

    public static function key(int $branchId): string
    {
        return 'prep_time:model:'.$branchId;
    }
}
