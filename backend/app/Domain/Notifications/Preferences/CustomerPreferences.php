<?php

namespace App\Domain\Notifications\Preferences;

use App\Domain\Customers\Models\Customer;
use App\Domain\Notifications\Router\NotificationKind;
use App\Domain\Notifications\WhatsApp\ConversationWindow;
use Illuminate\Contracts\Container\Container;

/**
 * A customer's notification switches, one per (purpose, channel), stored as
 * columns on `customers`:
 *
 *   order_updates.push     ← push_opt_in (the app's push switch, also PATCH /me)
 *   order_updates.whatsapp ← wa_order_updates
 *   order_updates.email    ← email_order_updates
 *   marketing.push         ← push_marketing (also brand/area topic membership)
 *   marketing.whatsapp     ← wa_opt_in (the explicit opt-in Meta requires)
 *
 * Order updates default on; WhatsApp marketing stays off until the customer
 * opts in. Replying STOP on WhatsApp overrides every WhatsApp switch: it is
 * reported as `whatsapp.opted_out` and nothing is sent there until START.
 */
final class CustomerPreferences
{
    /** API field → customers column. */
    public const COLUMNS = [
        'order_updates' => ['push' => 'push_opt_in', 'whatsapp' => 'wa_order_updates', 'email' => 'email_order_updates'],
        'marketing' => ['push' => 'push_marketing', 'whatsapp' => 'wa_opt_in'],
    ];

    public function __construct(private readonly Container $container) {}

    public function for(Customer $customer, NotificationKind $kind): ChannelPreferences
    {
        return match ($kind) {
            NotificationKind::Marketing => new ChannelPreferences(
                $this->flag($customer, 'push_marketing'),
                $this->flag($customer, 'wa_opt_in'),
                false,
            ),
            default => new ChannelPreferences(
                $this->flag($customer, 'push_opt_in'),
                $this->flag($customer, 'wa_order_updates'),
                $this->flag($customer, 'email_order_updates'),
            ),
        };
    }

    /**
     * The API shape of GET /me/notification-preferences.
     *
     * @return array{order_updates: array{push: bool, whatsapp: bool, email: bool}, marketing: array{push: bool, whatsapp: bool}, whatsapp: array{opted_out: bool, display_number: string|null}}
     */
    public function toArray(Customer $customer): array
    {
        $phone = $customer->user->phone;
        $window = $this->container->bound(ConversationWindow::class) ? $this->container->make(ConversationWindow::class) : null;
        $display = config('whatsapp.display_number');

        return [
            'order_updates' => [
                'push' => $this->flag($customer, 'push_opt_in'),
                'whatsapp' => $this->flag($customer, 'wa_order_updates'),
                'email' => $this->flag($customer, 'email_order_updates'),
            ],
            'marketing' => [
                'push' => $this->flag($customer, 'push_marketing'),
                'whatsapp' => $this->flag($customer, 'wa_opt_in'),
            ],
            'whatsapp' => [
                'opted_out' => $phone !== null && $phone !== '' && $window !== null && ! $window->canMessage($phone),
                'display_number' => is_string($display) && $display !== '' ? $display : null,
            ],
        ];
    }

    /**
     * Applies a partial update (only the switches sent change).
     *
     * @param  array<string, array<string, bool>>  $input  e.g. ['marketing' => ['push' => false]]
     * @return bool whether marketing push changed (topic membership must follow)
     */
    public function update(Customer $customer, array $input): bool
    {
        $changes = [];
        foreach (self::COLUMNS as $group => $fields) {
            foreach ($fields as $field => $column) {
                if (isset($input[$group]) && array_key_exists($field, $input[$group])) {
                    $changes[$column] = (bool) $input[$group][$field];
                }
            }
        }

        $marketingPushChanged = array_key_exists('push_marketing', $changes)
            && $changes['push_marketing'] !== $this->flag($customer, 'push_marketing');

        if ($changes !== []) {
            // The new columns are not mass-assignable on the shared Customer model.
            $customer->forceFill($changes)->save();
        }

        return $marketingPushChanged;
    }

    private function flag(Customer $customer, string $column): bool
    {
        return (bool) $customer->getAttribute($column);
    }
}
