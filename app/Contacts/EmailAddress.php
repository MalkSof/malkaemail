<?php

namespace App\Contacts;

/**
 * The single way to normalize addresses. Contacts and suppressions are matched
 * by it, so changing it requires migrating both tables.
 */
class EmailAddress
{
    public static function normalize(?string $value): ?string
    {
        $value = mb_strtolower(trim((string) $value));
        $at = strrpos($value, '@');

        if ($at === false || strlen($value) > 400) {
            return null;
        }

        $domain = substr($value, $at + 1);
        $ascii = $domain === '' ? false : @idn_to_ascii($domain);
        $email = substr($value, 0, $at + 1).($ascii === false ? $domain : $ascii);

        return strlen($email) <= 254 && filter_var($email, FILTER_VALIDATE_EMAIL) !== false ? $email : null;
    }

    public static function hash(string $normalized): string
    {
        return hash('sha256', $normalized);
    }
}
