<?php

namespace App\Domain\Seo;

use Illuminate\Http\Request;

/**
 * The language a public page renders in: `?lang=ar|en` wins, then the
 * browser's Accept-Language, then Arabic.
 */
final readonly class PageLocale
{
    public const SUPPORTED = ['ar', 'en'];

    public const FALLBACK = 'ar';

    public function __construct(
        public string $lang,
        /** True when `?lang` chose it, so the page doesn't vary by header. */
        public bool $explicit,
    ) {}

    public static function fromRequest(Request $request): self
    {
        $query = $request->query('lang');
        if (is_string($query) && in_array(strtolower($query), self::SUPPORTED, true)) {
            return new self(strtolower($query), true);
        }

        // getLanguages() is sorted by q-value: "en-GB,en;q=0.8" → en_GB, en.
        foreach ($request->getLanguages() as $language) {
            $primary = strtolower(substr($language, 0, 2));
            if (in_array($primary, self::SUPPORTED, true)) {
                return new self($primary, false);
            }
        }

        return new self(self::FALLBACK, false);
    }

    public function dir(): string
    {
        return $this->lang === 'ar' ? 'rtl' : 'ltr';
    }

    /** The other supported language, for the switcher. */
    public function other(): string
    {
        return $this->lang === 'ar' ? 'en' : 'ar';
    }

    /** Open Graph locale tag. */
    public function ogLocale(?string $lang = null): string
    {
        return ($lang ?? $this->lang) === 'ar' ? 'ar_SA' : 'en_US';
    }
}
