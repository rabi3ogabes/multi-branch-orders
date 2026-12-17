<?php

namespace App\Domain\Notifications\WhatsApp;

/**
 * Reads customer text: which language it is in, and whether it is one of the keywords
 * (STOP, START, a greeting) after trimming, lower-casing and dropping Arabic diacritics,
 * tatweel, punctuation and emoji around it.
 */
final class MessageText
{
    /** 'ar' or 'en' when the text says so, null when it has no letters (emoji, digits). */
    public static function language(?string $text): ?string
    {
        if ($text === null || $text === '') {
            return null;
        }

        $arabic = preg_match_all('/\p{Arabic}/u', $text);
        $latin = preg_match_all('/[A-Za-z]/', $text);

        if ($arabic > 0 && $arabic >= $latin) {
            return 'ar';
        }

        return $latin > 0 ? 'en' : null;
    }

    public static function normalize(?string $text): string
    {
        if ($text === null) {
            return '';
        }

        $text = (string) preg_replace('/[\x{064B}-\x{0652}\x{0640}]/u', '', $text);
        $text = (string) preg_replace('/^[^\p{L}\p{N}]+|[^\p{L}\p{N}]+$/u', '', $text);
        $text = (string) preg_replace('/\s+/u', ' ', $text);

        return mb_strtolower(trim($text));
    }

    /**
     * @param  list<string>  $keywords
     */
    public static function is(?string $text, array $keywords): bool
    {
        $text = self::normalize($text);

        return $text !== '' && in_array($text, array_map(self::normalize(...), $keywords), true);
    }

    /**
     * The whole text is the keyword, or starts with it as a word ("Hi there", "مرحبا بكم").
     *
     * @param  list<string>  $keywords
     */
    public static function startsWith(?string $text, array $keywords): bool
    {
        $text = self::normalize($text);
        if ($text === '') {
            return false;
        }

        foreach ($keywords as $keyword) {
            $keyword = self::normalize($keyword);
            if ($keyword !== '' && ($text === $keyword || str_starts_with($text, $keyword.' '))) {
                return true;
            }
        }

        return false;
    }

    /** The brand slug a QR code's prefilled text carries ("… #b:burger-house"), if any. */
    public static function brandTag(?string $text): ?string
    {
        if ($text === null || $text === '') {
            return null;
        }

        $tag = preg_quote((string) config('whatsapp.ordering.brand_tag', '#b:'), '/');

        return preg_match('/'.$tag.'([a-z0-9][a-z0-9-]{0,99})/i', $text, $m) === 1 ? strtolower($m[1]) : null;
    }

    /** Cuts to WhatsApp's field limits without breaking a multibyte character. */
    public static function limit(string $text, int $max): string
    {
        $text = trim($text);

        return mb_strlen($text) <= $max ? $text : rtrim(mb_substr($text, 0, $max - 1)).'…';
    }
}
