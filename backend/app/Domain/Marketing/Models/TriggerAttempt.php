<?php

namespace App\Domain\Marketing\Models;

use App\Domain\Marketing\Campaigns\CampaignTrigger;
use App\Domain\Marketing\Campaigns\SendOutcome;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * One occasion an automatic trigger already handled for a customer (its
 * dedupe key), whatever the sender answered, so the frequent scans skip it.
 *
 * @property int $id
 * @property CampaignTrigger $trigger
 * @property int $customer_id
 * @property string $dedupe_key
 * @property SendOutcome $outcome
 * @property int|null $branch_id
 * @property int|null $coupon_id
 * @property CarbonImmutable $attempted_at
 */
class TriggerAttempt extends Model
{
    public $timestamps = false;

    protected $table = 'marketing_trigger_attempts';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'trigger' => CampaignTrigger::class,
            'outcome' => SendOutcome::class,
            'attempted_at' => 'immutable_datetime',
        ];
    }
}
