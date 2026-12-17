<?php

namespace App\Domain\Analytics\PrepTime;

/**
 * A prep-time prediction and the model that made it. `model` is what is
 * stored on orders.prep_model: "v1", "v2.<version>" or, when the kitchen
 * typed its own estimate on accept, "kitchen".
 */
final readonly class PrepEstimate
{
    public const V1 = 'v1';

    public const KITCHEN = 'kitchen';

    public function __construct(
        public int $minutes,
        public string $model = self::V1,
    ) {}

    public static function v2Label(int $version): string
    {
        return 'v2.'.$version;
    }
}
