<?php

namespace App\Domain\Notifications\WhatsApp;

use App\Domain\Notifications\Enums\MessageCategory;

/** A template Meta has approved, as synced into the template manager. */
final readonly class ApprovedTemplate
{
    public function __construct(
        public string $name,
        public string $language,
        public MessageCategory $category,
        public int $bodyParamCount,
    ) {}
}
