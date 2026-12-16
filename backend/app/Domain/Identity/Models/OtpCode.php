<?php

namespace App\Domain\Identity\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property string $phone
 * @property string $code_hash
 * @property string $channel
 * @property int $attempts
 * @property CarbonImmutable $expires_at
 * @property CarbonImmutable|null $consumed_at
 * @property string|null $ip
 * @property CarbonImmutable $created_at
 */
class OtpCode extends Model
{
    protected $fillable = ['phone', 'code_hash', 'channel', 'attempts', 'expires_at', 'consumed_at', 'ip'];

    protected function casts(): array
    {
        return [
            'attempts' => 'integer',
            'expires_at' => 'immutable_datetime',
            'consumed_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
        ];
    }
}
