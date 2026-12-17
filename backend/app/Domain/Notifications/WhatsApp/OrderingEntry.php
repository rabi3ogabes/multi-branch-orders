<?php

namespace App\Domain\Notifications\WhatsApp;

use App\Domain\Branches\Models\Brand;
use App\Domain\Notifications\WhatsApp\Inbound\InboundMessage;
use App\Domain\Notifications\WhatsApp\Models\WhatsAppContact;
use App\Domain\Tenancy\TenantScope;
use Illuminate\Support\Collection;

/**
 * Ordering on WhatsApp starts with the customer: "Hi", a QR code's prefilled text or any
 * first message gets the brand menu (reply buttons for up to three brands, a list for
 * more); picking a brand, or a QR code that named one, gets a one-tap sign-in link to
 * that brand's storefront. Because the customer wrote first, the order updates that
 * follow inside the 24-hour window are free.
 */
final class OrderingEntry
{
    public const string BRAND_REPLY_PREFIX = 'brand:';

    private const int MAX_BUTTONS = 3;

    private const int MAX_LIST_ROWS = 10;

    public function __construct(
        private readonly ServiceReplies $replies,
        private readonly OrderingLinks $links,
    ) {}

    public function respond(WhatsAppContact $contact, InboundMessage $message, string $locale, bool $isFirstMessage): void
    {
        $brands = $this->brands();

        $picked = $this->pickedBrand($message, $brands);
        if ($picked !== null) {
            $this->sendLink($contact, $picked, $locale);

            return;
        }

        $asked = MessageText::startsWith($message->text, $this->keywords('greetings'))
            || MessageText::brandTag($message->text) !== null
            || $message->replyId !== null;
        $cooledDown = $contact->last_menu_at === null
            || $contact->last_menu_at->addMinutes((int) config('whatsapp.ordering.menu_cooldown_minutes', 10))->isPast();

        if (! $asked && ! $isFirstMessage && ! $cooledDown) {
            return;
        }

        if ($brands->isEmpty()) {
            $this->replies->text($contact, 'whatsapp.ordering_closed', __('whatsapp.closed', [], $locale));
        } elseif ($brands->count() === 1) {
            // One brand: nothing to choose, straight to its ordering link.
            $this->sendLink($contact, $brands->first(), $locale);
        } else {
            $this->sendMenu($contact, $brands, $locale);
        }
    }

    /**
     * Active brands of the company this number serves, in menu order.
     *
     * @return Collection<int, Brand>
     */
    public function brands(): Collection
    {
        $companyId = ServiceReplies::companyId();
        if ($companyId === null) {
            return new Collection;
        }

        return Brand::query()
            ->withoutGlobalScope(TenantScope::class)
            ->where('company_id', $companyId)
            ->where('is_active', true)
            ->orderBy('sort')
            ->orderBy('name_en')
            ->get();
    }

    /**
     * @param  Collection<int, Brand>  $brands
     */
    private function pickedBrand(InboundMessage $message, Collection $brands): ?Brand
    {
        $slug = $message->replyId !== null && str_starts_with($message->replyId, self::BRAND_REPLY_PREFIX)
            ? substr($message->replyId, strlen(self::BRAND_REPLY_PREFIX))
            : MessageText::brandTag($message->text);

        return $slug === null ? null : $brands->first(fn (Brand $brand) => $brand->slug === $slug);
    }

    /**
     * @param  Collection<int, Brand>  $brands
     */
    private function sendMenu(WhatsAppContact $contact, Collection $brands, string $locale): void
    {
        $name = MessageText::limit((string) $contact->profile_name, 40);
        $body = trim(($name !== '' ? __('whatsapp.menu.hello_named', ['name' => $name], $locale) : __('whatsapp.menu.hello', [], $locale))
            .' '.__('whatsapp.menu.body', [], $locale));
        $footer = MessageText::limit(__('whatsapp.menu.footer', [], $locale), 60);

        if ($brands->count() <= self::MAX_BUTTONS) {
            $interactive = [
                'type' => 'button',
                'body' => ['text' => $body],
                'footer' => ['text' => $footer],
                'action' => ['buttons' => $brands->map(fn (Brand $brand) => [
                    'type' => 'reply',
                    'reply' => [
                        'id' => self::BRAND_REPLY_PREFIX.$brand->slug,
                        'title' => MessageText::limit($this->brandName($brand, $locale), 20),
                    ],
                ])->values()->all()],
            ];
        } else {
            $interactive = [
                'type' => 'list',
                'body' => ['text' => $body],
                'footer' => ['text' => $footer],
                'action' => [
                    'button' => MessageText::limit(__('whatsapp.menu.button', [], $locale), 20),
                    'sections' => [[
                        'title' => MessageText::limit(__('whatsapp.menu.section', [], $locale), 24),
                        'rows' => $brands->take(self::MAX_LIST_ROWS)->map(fn (Brand $brand) => array_filter([
                            'id' => self::BRAND_REPLY_PREFIX.$brand->slug,
                            'title' => MessageText::limit($this->brandName($brand, $locale), 24),
                            'description' => MessageText::limit((string) ($locale === 'ar' ? ($brand->tagline_ar ?? $brand->tagline_en) : ($brand->tagline_en ?? $brand->tagline_ar)), 72),
                        ], fn (string $value) => $value !== ''))->values()->all(),
                    ]],
                ],
            ];
        }

        $result = $this->replies->interactive($contact, 'whatsapp.ordering_menu', $interactive);
        if ($result->ok) {
            $contact->forceFill(['last_menu_at' => now()])->save();
        }
    }

    private function sendLink(WhatsAppContact $contact, ?Brand $brand, string $locale): void
    {
        $url = $this->links->issue($contact, $brand, $locale);
        if ($url === null) {
            return;
        }

        $minutes = OrderingLinks::ttlMinutes();
        $body = $brand === null
            ? __('whatsapp.link.body_any', ['minutes' => $minutes], $locale)
            : __('whatsapp.link.body', ['brand' => $this->brandName($brand, $locale), 'minutes' => $minutes], $locale);

        $this->replies->interactive($contact, 'whatsapp.ordering_link', [
            'type' => 'cta_url',
            'body' => ['text' => $body],
            'footer' => ['text' => MessageText::limit(__('whatsapp.link.footer', [], $locale), 60)],
            'action' => [
                'name' => 'cta_url',
                'parameters' => [
                    'display_text' => MessageText::limit(__('whatsapp.link.button', [], $locale), 20),
                    'url' => $url,
                ],
            ],
        ]);
    }

    private function brandName(Brand $brand, string $locale): string
    {
        return $locale === 'ar' ? ($brand->name_ar ?: $brand->name_en) : ($brand->name_en ?: $brand->name_ar);
    }

    /**
     * @return list<string>
     */
    private function keywords(string $kind): array
    {
        $keywords = config('whatsapp.keywords.'.$kind, []);

        return is_array($keywords) ? array_values(array_filter($keywords, 'is_string')) : [];
    }
}
