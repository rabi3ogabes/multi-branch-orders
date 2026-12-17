<?php

namespace App\Domain\Notifications\Router;

use App\Domain\Identity\Enums\ClientApp;
use Closure;

/**
 * One message to route: what it is, how urgent, where it deep-links, and its
 * words per language (`content`, called once per language actually used).
 *
 * - `inApp`: a live in-app surface already shows it for free (the Reverb
 *   tracking broadcast, the restaurant board).
 * - `urgent`: the person must not miss it, so an out-of-app channel is
 *   needed on top of the in-app surface.
 */
final readonly class Notification
{
    /**
     * @param  array<string, string>  $pushData  FCM data, every value a string
     * @param  Closure(string): NotificationContent  $content
     * @param  array<string, mixed>  $meta  stored on each log row
     */
    public function __construct(
        public string $event,
        public NotificationKind $kind,
        public ClientApp $app,
        public bool $inApp,
        public bool $urgent,
        public array $pushData,
        public Closure $content,
        public ?string $link = null,
        public ?string $collapseKey = null,
        public ?string $whatsappTemplate = null,
        public ?int $companyId = null,
        public ?int $brandId = null,
        public ?int $branchId = null,
        public ?int $orderId = null,
        public array $meta = [],
    ) {}

    public function content(string $locale): NotificationContent
    {
        return ($this->content)($locale);
    }
}
