<?php

namespace App\Domain\Identity\Models;

use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One sensitive admin action: who did it, to whom, and from where.
 * Written once and never changed.
 *
 * @property int $id
 * @property int|null $company_id
 * @property int|null $actor_id
 * @property int|null $subject_user_id
 * @property string $action
 * @property string|null $ip_address
 * @property string|null $user_agent
 * @property array<string, mixed>|null $context
 * @property CarbonImmutable $created_at
 * @property-read User|null $actor
 * @property-read User|null $subjectUser
 */
class AuditLog extends Model
{
    public const UPDATED_AT = null;

    public const IMPERSONATION_STARTED = 'impersonation.started';

    public const IMPERSONATION_STOPPED = 'impersonation.stopped';

    protected $fillable = ['company_id', 'actor_id', 'subject_user_id', 'action', 'ip_address', 'user_agent', 'context'];

    protected function casts(): array
    {
        return [
            'context' => 'array',
            'created_at' => 'immutable_datetime',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_id');
    }

    /** @return BelongsTo<User, $this> */
    public function subjectUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'subject_user_id');
    }
}
