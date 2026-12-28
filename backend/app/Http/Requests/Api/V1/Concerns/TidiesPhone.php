<?php

namespace App\Http\Requests\Api\V1\Concerns;

use App\Domain\Identity\Otp\PhoneNumber;

/**
 * People write a phone as "5512-3456", "(+974) 5512.3456" or in Arabic
 * digits. Those are the same number, so they are kept as digits; anything
 * else (words, two numbers in one field) is left for the rule to refuse.
 */
trait TidiesPhone
{
    /** The shape an address's contact phone is stored in. */
    protected const PHONE_RULE = 'regex:/^\+?[0-9 ]{6,20}$/';

    /** The longest phone number there is (E.164). */
    private const LONGEST_PHONE = 15;

    protected static function tidyPhone(mixed $phone): mixed
    {
        // Already fine, or more than digits and the usual separators.
        if (! is_string($phone)
            || preg_match('/^\+?[0-9 ]*$/', $phone) === 1
            || preg_match('/^[\p{Nd}\p{Pd}\p{Cf}\s().+]+$/u', $phone) !== 1) {
            return $phone;
        }

        $digits = PhoneNumber::digits($phone);

        return $digits === '' || strlen($digits) > self::LONGEST_PHONE
            ? $phone
            : (str_contains($phone, '+') ? '+' : '').$digits;
    }
}
