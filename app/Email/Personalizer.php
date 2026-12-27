<?php

namespace App\Email;

use App\Models\Contact;
use App\Models\CustomField;
use App\Models\User;

/**
 * Replaces {{ first_name }} and {{ first_name | friend }}, where the second
 * part is used when the contact has no value.
 */
class Personalizer
{
    private const PATTERN = '/\{\{\s*([a-z0-9_]+)\s*(?:\|([^{}]*))?\}\}/i';

    public const UNSUBSCRIBE = 'unsubscribe_url';

    /** @return array<string, string> Key => label */
    public static function variables(): array
    {
        return [
            'first_name' => __('First name'),
            'last_name' => __('Last name'),
            'email' => __('Email'),
            ...CustomField::orderBy('name')->pluck('name', 'key')->all(),
        ];
    }

    /**
     * The fixed ones win over a custom field with the same key.
     *
     * @return array<string, string>
     */
    public static function valuesFor(Contact $contact): array
    {
        return [
            ...array_map(self::format(...), $contact->fields),
            'first_name' => (string) $contact->first_name,
            'last_name' => (string) $contact->last_name,
            'email' => $contact->email,
        ];
    }

    /** @return array<string, string> For previews and tests */
    public static function sampleFor(User $user): array
    {
        return [
            ...CustomField::pluck('name', 'key')->map(fn (string $name) => "[{$name}]")->all(),
            'first_name' => strtok($user->name, ' ') ?: '',
            'last_name' => '',
            'email' => $user->email,
        ];
    }

    /** @param array<string, string> $values */
    public static function html(string $html, array $values): string
    {
        // Inside HTML the fallback is already encoded.
        return self::replace($html, $values, fn (string $value) => e($value), fn (string $fallback) => $fallback);
    }

    /** @param array<string, string> $values */
    public static function text(string $text, array $values): string
    {
        return self::replace($text, $values, fn (string $value) => $value, fn (string $fallback) => $fallback);
    }

    /**
     * A subject is one line, whatever the contact data says.
     *
     * @param  array<string, string>  $values
     */
    public static function subject(string $subject, array $values): string
    {
        return trim((string) preg_replace('/\s+/u', ' ', self::text($subject, $values)));
    }

    /**
     * Variables that do not exist, to warn before sending.
     *
     * @return list<string>
     */
    public static function unknown(string $text): array
    {
        preg_match_all(self::PATTERN, $text, $matches);

        return array_values(array_diff(
            array_unique(array_map(strtolower(...), $matches[1])),
            array_keys(self::variables()),
            [self::UNSUBSCRIBE],
        ));
    }

    /**
     * @param  array<string, string>  $values
     * @param  callable(string): string  $encode
     * @param  callable(string): string  $fallback
     */
    private static function replace(string $text, array $values, callable $encode, callable $fallback): string
    {
        return (string) preg_replace_callback(self::PATTERN, function (array $match) use ($values, $encode, $fallback): string {
            $value = $values[strtolower($match[1])] ?? '';

            return $value !== '' ? $encode($value) : $fallback(trim($match[2] ?? ''));
        }, $text);
    }

    private static function format(string|int|float|bool $value): string
    {
        return match (true) {
            $value === true => __('Yes'),
            $value === false => __('No'),
            // Dates are stored as 2026-12-31.
            is_string($value) && preg_match('/\A(\d{4})-(\d{2})-(\d{2})\z/', $value, $date) === 1 => "{$date[3]}/{$date[2]}/{$date[1]}",
            default => (string) $value,
        };
    }
}
