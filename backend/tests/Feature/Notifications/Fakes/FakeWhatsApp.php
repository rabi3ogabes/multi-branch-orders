<?php

namespace Tests\Feature\Notifications\Fakes;

use App\Domain\Notifications\Enums\MessageCategory;
use App\Domain\Notifications\WhatsApp\ApprovedTemplate;
use App\Domain\Notifications\WhatsApp\ConversationWindow;
use App\Domain\Notifications\WhatsApp\WhatsAppGateway;
use App\Domain\Notifications\WhatsApp\WhatsAppSendResult;
use App\Domain\Notifications\WhatsApp\WhatsAppTemplates;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Foundation\Application;

/**
 * One fake for the three WhatsApp contracts: a window per phone, STOP per
 * phone, approved templates by name, and a gateway that records sends.
 */
final class FakeWhatsApp implements ConversationWindow, WhatsAppGateway, WhatsAppTemplates
{
    /** @var array<string, CarbonImmutable> */
    public array $open = [];

    /** @var list<string> */
    public array $stopped = [];

    /** @var array<string, ApprovedTemplate> */
    public array $templates = [];

    /** @var list<array{kind: string, to: string, body?: string, name?: string, language?: string, params?: list<string>}> */
    public array $sent = [];

    public ?string $failWith = null;

    private int $next = 1;

    public static function install(Application $app): self
    {
        $fake = new self;
        $app->instance(ConversationWindow::class, $fake);
        $app->instance(WhatsAppGateway::class, $fake);
        $app->instance(WhatsAppTemplates::class, $fake);

        return $fake;
    }

    public function openWindow(string $phone, int $hours = 24): self
    {
        $this->open[$phone] = CarbonImmutable::now()->addHours($hours);

        return $this;
    }

    public function approve(string $name, MessageCategory $category = MessageCategory::Utility, int $params = 3, string $language = 'en'): self
    {
        $this->templates[$name] = new ApprovedTemplate($name, $language, $category, $params);

        return $this;
    }

    public function openUntil(string $phone): ?CarbonImmutable
    {
        $until = $this->open[$phone] ?? null;

        return $until !== null && $until->isFuture() ? $until : null;
    }

    public function isOpen(string $phone): bool
    {
        return $this->openUntil($phone) !== null;
    }

    public function canMessage(string $phone): bool
    {
        return ! in_array($phone, $this->stopped, true);
    }

    public function find(string $name, string $language): ?ApprovedTemplate
    {
        return $this->templates[$name] ?? null;
    }

    public function sendText(string $to, string $body, bool $previewUrl = false): WhatsAppSendResult
    {
        $this->sent[] = ['kind' => 'text', 'to' => $to, 'body' => $body];

        return $this->result();
    }

    public function sendTemplate(string $to, string $name, string $language, array $bodyParams = [], array $components = []): WhatsAppSendResult
    {
        $this->sent[] = ['kind' => 'template', 'to' => $to, 'name' => $name, 'language' => $language, 'params' => $bodyParams];

        return $this->result();
    }

    public function sendInteractive(string $to, array $interactive): WhatsAppSendResult
    {
        $this->sent[] = ['kind' => 'interactive', 'to' => $to];

        return $this->result();
    }

    private function result(): WhatsAppSendResult
    {
        return $this->failWith !== null
            ? WhatsAppSendResult::failed($this->failWith, 131047)
            : WhatsAppSendResult::sent('wamid.'.$this->next++);
    }
}
