<?php

namespace App\Domain\Marketing\Broadcasts;

/**
 * A/B assignment, pure and deterministic: the same customer always lands in
 * the same variant of the same broadcast (a retry after quiet hours too),
 * spread by weight. A hash of "broadcast:customer" picks a point on the
 * weight line.
 */
final class VariantPicker
{
    /**
     * @template TVariant of array{key: string, weight?: int|float|string|null}
     *
     * @param  list<TVariant>  $variants
     * @return TVariant|null
     */
    public static function pick(array $variants, int $broadcastId, int $customerId): ?array
    {
        if ($variants === []) {
            return null;
        }

        $weights = array_map(fn (array $v) => max(0, (int) ($v['weight'] ?? 0)), $variants);
        $total = array_sum($weights);
        if ($total <= 0) {
            return $variants[0];
        }

        $point = self::bucket($broadcastId, $customerId) % $total;
        foreach ($variants as $i => $variant) {
            if ($point < $weights[$i]) {
                return $variant;
            }
            $point -= $weights[$i];
        }

        return $variants[array_key_last($variants)];
    }

    /** A stable, evenly spread number for this broadcast and customer. */
    public static function bucket(int $broadcastId, int $customerId): int
    {
        return (int) hexdec(substr(hash('sha256', $broadcastId.':'.$customerId), 0, 7));
    }
}
