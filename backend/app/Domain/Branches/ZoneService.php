<?php

namespace App\Domain\Branches;

use App\Domain\Branches\Models\Branch;
use App\Domain\Branches\Models\BranchHourException;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Which branches deliver to a point, nearest first.
 *
 * PostgreSQL: one indexed PostGIS query (ST_Covers on the GiST-indexed zone,
 * ordered by true distance on the geography column).
 * Other databases (SQLite in tests, local dev): bounding-box prefilter in
 * SQL, exact point-in-polygon and haversine distance in PHP. Both paths
 * return the same answer; tests run both.
 */
final class ZoneService
{
    /**
     * @return Collection<int, array{branch: Branch, distance_km: float}>
     */
    public function branchesCovering(float $lat, float $lng, ?int $brandId = null): Collection
    {
        $query = Branch::query()
            ->with(['brand', 'hourExceptions' => self::upcomingExceptions(CarbonImmutable::now())])
            ->where('is_active', true)
            ->whereNotNull('delivery_zone')
            ->when($brandId !== null, fn (Builder $q) => $q->where('brand_id', $brandId));

        return $this->usesPostgis()
            ? $this->viaPostgis($query, $lat, $lng)
            : $this->viaPhp($query, $lat, $lng);
    }

    /**
     * Eager-load constraint for Branch::hours(): the exceptions from two days
     * back (covers yesterday in any branch timezone), one query for all.
     *
     * @return Closure(HasMany<BranchHourException, Branch>): void
     */
    public static function upcomingExceptions(CarbonImmutable $now): Closure
    {
        $from = $now->utc()->subDays(2)->toDateString();

        return static function ($query) use ($from): void {
            $query->where('date', '>=', $from);
        };
    }

    public function usesPostgis(): bool
    {
        return DB::connection()->getDriverName() === 'pgsql';
    }

    /**
     * @param  Builder<Branch>  $query
     * @return Collection<int, array{branch: Branch, distance_km: float}>
     */
    private function viaPostgis(Builder $query, float $lat, float $lng): Collection
    {
        $point = 'ST_SetSRID(ST_MakePoint(?, ?), 4326)';

        return $query
            ->select('branches.*')
            ->selectRaw("ST_Distance(location, {$point}::geography) / 1000 AS distance_km", [$lng, $lat])
            ->whereRaw("ST_Covers(zone, {$point})", [$lng, $lat])
            ->orderBy('distance_km')
            ->get()
            ->map(fn (Branch $branch) => [
                'branch' => $branch,
                'distance_km' => round((float) $branch->getAttribute('distance_km'), 2),
            ])
            ->values();
    }

    /**
     * @param  Builder<Branch>  $query
     * @return Collection<int, array{branch: Branch, distance_km: float}>
     */
    private function viaPhp(Builder $query, float $lat, float $lng): Collection
    {
        return $query
            ->where('zone_min_lat', '<=', $lat)->where('zone_max_lat', '>=', $lat)
            ->where('zone_min_lng', '<=', $lng)->where('zone_max_lng', '>=', $lng)
            ->get()
            ->filter(fn (Branch $branch) => $branch->coversPoint($lat, $lng))
            ->map(fn (Branch $branch) => [
                'branch' => $branch,
                'distance_km' => round(self::haversineKm($lat, $lng, $branch->lat, $branch->lng), 2),
            ])
            ->sortBy('distance_km')
            ->values();
    }

    public static function haversineKm(float $lat1, float $lng1, float $lat2, float $lng2): float
    {
        $dLat = deg2rad($lat2 - $lat1);
        $dLng = deg2rad($lng2 - $lng1);
        $a = sin($dLat / 2) ** 2 + cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * sin($dLng / 2) ** 2;

        return 6371.0088 * 2 * atan2(sqrt($a), sqrt(1 - $a));
    }
}
