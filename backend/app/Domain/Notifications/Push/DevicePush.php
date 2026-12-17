<?php

namespace App\Domain\Notifications\Push;

use App\Domain\Identity\Enums\ClientApp;
use App\Domain\Identity\Models\Device;
use App\Domain\Notifications\Support\Locales;
use App\Models\User;
use Closure;

/**
 * Pushes to one user's devices of one app, one message per device language
 * (device locale, else the user's, else the app default). Tokens the push
 * service reports as gone are deleted on the spot.
 */
final class DevicePush
{
    public function __construct(private readonly PushSender $sender) {}

    public function deviceCount(User $user, ClientApp $app): int
    {
        return Device::query()->where('user_id', $user->id)->where('app', $app->value)->count();
    }

    /**
     * @param  Closure(string): PushMessage  $message  builds the message for a locale
     */
    public function send(User $user, ClientApp $app, Closure $message): PushOutcome
    {
        $devices = Device::query()
            ->where('user_id', $user->id)
            ->where('app', $app->value)
            ->get(['id', 'fcm_token', 'locale']);

        $tokens = 0;
        $gone = [];
        $groups = $devices->groupBy(fn (Device $d): string => Locales::resolve($d->locale, $user->locale));

        foreach ($groups as $locale => $group) {
            $list = array_values($group->pluck('fcm_token')->map(fn (mixed $t): string => (string) $t)->all());
            $tokens += count($list);
            $gone = [...$gone, ...$this->sender->send($message((string) $locale), $list)];
        }

        if ($gone !== []) {
            Device::query()->whereIn('fcm_token', $gone)->delete();
        }

        return new PushOutcome($tokens, count(array_unique($gone)), array_values(array_unique(array_map('strval', array_keys($groups->all())))));
    }
}
