<?php

namespace App\Domain\Analytics\PrepTime;

/** The outcome of one training run for one branch. */
enum PrepModelStatus: string
{
    /** Enough samples and beat v1 on the hold-out: predicts for the branch. */
    case Activated = 'activated';

    /** Too few samples after trimming: the branch stays on v1. */
    case ThinData = 'thin_data';

    /** Enough samples, but not better than v1 by the margin: stays on v1. */
    case NotBetter = 'not_better';

    public function label(): string
    {
        return __('prep_time.status.'.$this->value);
    }

    public function color(): string
    {
        return match ($this) {
            self::Activated => 'success',
            self::ThinData => 'gray',
            self::NotBetter => 'warning',
        };
    }
}
