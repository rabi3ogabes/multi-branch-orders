<?php

namespace App\Domain\Notifications\WhatsApp;

use App\Domain\Notifications\WhatsApp\Models\WhatsAppTemplate;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Factory as Http;
use Illuminate\Http\Client\Response;
use RuntimeException;

/**
 * Pulls every message template of the WhatsApp Business Account
 * (GET /{waba_id}/message_templates, following the paging cursors) and upserts them by
 * name + language. Templates Meta no longer returns are marked DELETED so they are never
 * sent. The `enabled` switch set in the admin survives every sync.
 */
final class TemplateSync
{
    private const int MAX_PAGES = 50;

    public function __construct(private readonly Http $http) {}

    /** True once the Business Account and its access token are set, so there is something to sync. */
    public static function configured(): bool
    {
        return (string) config('whatsapp.cloud.business_account_id') !== ''
            && (string) config('whatsapp.cloud.access_token') !== '';
    }

    /**
     * @return array{synced: int, approved: int, removed: int}
     *
     * @throws RuntimeException when the account is not configured or Meta refuses
     */
    public function run(): array
    {
        $waba = (string) config('whatsapp.cloud.business_account_id');
        $token = (string) config('whatsapp.cloud.access_token');
        if (! self::configured()) {
            throw new RuntimeException('Add the WhatsApp provider in Settings → Integrations (or set WHATSAPP_BUSINESS_ACCOUNT_ID and WHATSAPP_ACCESS_TOKEN) to sync templates.');
        }

        $startedAt = now()->subSecond()->startOfSecond()->toImmutable();
        $url = rtrim((string) config('whatsapp.cloud.graph_url'), '/').'/'.config('whatsapp.cloud.api_version').'/'.$waba.'/message_templates';
        $query = ['fields' => 'id,name,language,status,category,components', 'limit' => 100];
        $synced = 0;
        $approved = 0;

        for ($page = 0; $url !== null && $page < self::MAX_PAGES; $page++) {
            $response = $this->get($url, $token, $query);
            $query = [];

            foreach ((array) $response->json('data', []) as $template) {
                if (is_array($template) && $this->upsert($template, $startedAt)) {
                    $synced++;
                    $approved += ($template['status'] ?? null) === WhatsAppTemplate::APPROVED ? 1 : 0;
                }
            }

            // The next-page URL already carries the cursor and the original query.
            $next = $response->json('paging.next');
            $url = is_string($next) && $next !== '' ? $next : null;
        }

        $removed = $url === null
            ? WhatsAppTemplate::query()
                ->where(fn ($q) => $q->whereNull('synced_at')->orWhere('synced_at', '<', $startedAt))
                ->where('status', '!=', 'DELETED')
                ->update(['status' => 'DELETED', 'updated_at' => now()])
            : 0;

        return ['synced' => $synced, 'approved' => $approved, 'removed' => $removed];
    }

    /**
     * @param  array<string, mixed>  $query
     */
    private function get(string $url, string $token, array $query): Response
    {
        try {
            $response = $this->http->withToken($token)->acceptJson()
                ->timeout((int) config('whatsapp.cloud.timeout', 10))
                // No query on later pages: an empty one would strip the cursor from Meta's URL.
                ->get($url, $query === [] ? null : $query);
        } catch (ConnectionException $e) {
            throw new RuntimeException('WhatsApp Cloud API unreachable: '.$e->getMessage(), previous: $e);
        }

        if ($response->failed()) {
            $message = $response->json('error.message');
            throw new RuntimeException('Meta refused the template sync: '.(is_string($message) ? $message : 'HTTP '.$response->status()));
        }

        return $response;
    }

    /**
     * @param  array<string, mixed>  $template
     */
    private function upsert(array $template, \DateTimeInterface $syncedAt): bool
    {
        $name = $template['name'] ?? null;
        $language = $template['language'] ?? null;
        if (! is_string($name) || $name === '' || ! is_string($language) || $language === '') {
            return false;
        }

        $components = array_values(array_filter((array) ($template['components'] ?? []), 'is_array'));
        $body = null;
        foreach ($components as $component) {
            if (strtoupper((string) ($component['type'] ?? '')) === 'BODY' && is_string($component['text'] ?? null)) {
                $body = $component['text'];
            }
        }

        WhatsAppTemplate::query()->updateOrCreate(['name' => $name, 'language' => $language], [
            'meta_id' => is_scalar($template['id'] ?? null) ? (string) $template['id'] : null,
            'category' => strtoupper(is_string($template['category'] ?? null) ? $template['category'] : 'UTILITY'),
            'status' => strtoupper(is_string($template['status'] ?? null) ? $template['status'] : 'PENDING'),
            'components' => $components,
            'body_param_count' => WhatsAppTemplate::countBodyParams($body),
            'synced_at' => $syncedAt,
        ]);

        return true;
    }
}
