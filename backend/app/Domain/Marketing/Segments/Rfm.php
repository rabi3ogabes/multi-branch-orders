<?php

namespace App\Domain\Marketing\Segments;

/**
 * RFM maths, pure. Scores are quintiles within one company: 5 is the best
 * fifth (most recent, most frequent, biggest spenders), 1 the worst. Equal
 * values always share a score.
 */
final class Rfm
{
    /**
     * @template TKey of array-key
     *
     * @param  array<TKey, int|float>  $values
     * @return array<TKey, int> 1–5 per key
     */
    public static function quintiles(array $values, bool $higherIsBetter = true): array
    {
        $n = count($values);
        if ($n === 0) {
            return [];
        }

        $sorted = array_values($values);
        $higherIsBetter ? sort($sorted) : rsort($sorted);

        $firstRank = [];
        foreach ($sorted as $rank => $value) {
            $firstRank[(string) $value] ??= $rank;
        }

        $scores = [];
        foreach ($values as $key => $value) {
            $scores[$key] = intdiv($firstRank[(string) $value] * 5, $n) + 1;
        }

        return $scores;
    }

    /**
     * new (one order, first one recent) → lost → at risk → VIP → active.
     *
     * @param  array{new_days: int, at_risk_days: int, lost_days: int, vip_min_score: int}  $rules
     */
    public static function segment(int $ordersTotal, int $daysSinceFirst, int $recencyDays, int $r, int $f, int $m, array $rules): Segment
    {
        return match (true) {
            $ordersTotal <= 1 && $daysSinceFirst < $rules['new_days'] => Segment::New,
            $recencyDays > $rules['lost_days'] => Segment::Lost,
            $recencyDays > $rules['at_risk_days'] => Segment::AtRisk,
            min($r, $f, $m) >= $rules['vip_min_score'] => Segment::Vip,
            default => Segment::Active,
        };
    }

    /**
     * The segment rules from config/marketing.php.
     *
     * @return array{window_days: int, new_days: int, at_risk_days: int, lost_days: int, vip_min_score: int}
     */
    public static function rules(): array
    {
        return [
            'window_days' => (int) config('marketing.segments.window_days', 90),
            'new_days' => (int) config('marketing.segments.new_days', 30),
            'at_risk_days' => (int) config('marketing.segments.at_risk_days', 30),
            'lost_days' => (int) config('marketing.segments.lost_days', 60),
            'vip_min_score' => (int) config('marketing.segments.vip_min_score', 4),
        ];
    }
}
