<?php

namespace App\Domain\Shared\Concerns;

/**
 * Bilingual columns stored side by side (`name_en`, `name_ar`).
 * `$model->localized('name')` returns the value for the current locale,
 * falling back to English, then Arabic.
 */
trait HasLocalizedFields
{
    public function localized(string $field, ?string $locale = null): string
    {
        $locale ??= app()->getLocale();

        foreach ([$locale, 'en', 'ar'] as $candidate) {
            $value = $this->getAttribute($field.'_'.$candidate);
            if (is_string($value) && $value !== '') {
                return $value;
            }
        }

        return '';
    }

    /**
     * @return array{en: string|null, ar: string|null}
     */
    public function translations(string $field): array
    {
        /** @var string|null $en */
        $en = $this->getAttribute($field.'_en');
        /** @var string|null $ar */
        $ar = $this->getAttribute($field.'_ar');

        return ['en' => $en, 'ar' => $ar];
    }
}
