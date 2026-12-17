<?php

namespace App\Domain\Notifications\WhatsApp;

use App\Domain\Notifications\WhatsApp\Models\WhatsAppTemplate;

/**
 * Approved, enabled templates from the template manager. Language fallback: the exact
 * code (en_US), then the same language (en, en_GB …), then the WhatsApp default
 * locale, then any approved translation.
 */
final class DatabaseWhatsAppTemplates implements WhatsAppTemplates
{
    public function find(string $name, string $language): ?ApprovedTemplate
    {
        $candidates = WhatsAppTemplate::query()->usable()->where('name', $name)->get();
        if ($candidates->isEmpty()) {
            return null;
        }

        $base = fn (string $code): string => strtolower(strtok(str_replace('-', '_', $code), '_') ?: $code);
        $wanted = strtolower(str_replace('-', '_', $language));
        $default = (string) config('whatsapp.default_locale', 'ar');

        $template = $candidates->first(fn (WhatsAppTemplate $t) => strtolower($t->language) === $wanted)
            ?? $candidates->first(fn (WhatsAppTemplate $t) => $base($t->language) === $base($language))
            ?? $candidates->first(fn (WhatsAppTemplate $t) => $base($t->language) === $base($default))
            ?? $candidates->sortBy('language')->first();

        return $template === null ? null : new ApprovedTemplate(
            $template->name,
            $template->language,
            $template->messageCategory(),
            $template->body_param_count,
        );
    }
}
