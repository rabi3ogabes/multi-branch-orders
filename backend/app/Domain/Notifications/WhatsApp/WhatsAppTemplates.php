<?php

namespace App\Domain\Notifications\WhatsApp;

interface WhatsAppTemplates
{
    /** The approved template with this name in this language (falls back to any approved language), or null. */
    public function find(string $name, string $language): ?ApprovedTemplate;
}
