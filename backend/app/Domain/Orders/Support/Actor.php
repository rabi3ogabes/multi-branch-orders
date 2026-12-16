<?php

namespace App\Domain\Orders\Support;

use App\Domain\Orders\Enums\ActorType;
use App\Models\User;

/** Who is changing an order, for the audit trail. */
final readonly class Actor
{
    public function __construct(public ActorType $type, public ?int $id = null) {}

    public static function system(): self
    {
        return new self(ActorType::System);
    }

    public static function customer(User $user): self
    {
        return new self(ActorType::Customer, $user->id);
    }

    public static function staff(User $user): self
    {
        return new self(ActorType::Staff, $user->id);
    }

    public static function driver(User $user): self
    {
        return new self(ActorType::Driver, $user->id);
    }
}
