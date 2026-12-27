<?php

namespace App\Enums;

use Carbon\CarbonImmutable;

enum CustomFieldType: string
{
    case Text = 'text';
    case Number = 'number';
    case Date = 'date';
    case Boolean = 'boolean';

    public function label(): string
    {
        return match ($this) {
            self::Text => __('Text'),
            self::Number => __('Number'),
            self::Date => __('Date'),
            self::Boolean => __('Yes or no'),
        };
    }

    /**
     * Turns what a person typed, or a CSV cell, into the stored value.
     * Returns null when it is not valid for this type.
     *
     * @param  string  $dateOrder  "dmy" or "mdy". ISO dates are always accepted.
     */
    public function parse(string $value, string $dateOrder = 'dmy'): string|int|float|bool|null
    {
        return match ($this) {
            self::Text => mb_strlen($value) <= 500 ? $value : null,
            self::Number => $this->parseNumber($value),
            self::Date => $this->parseDate($value, $dateOrder),
            self::Boolean => match (mb_strtolower($value)) {
                '1', 'true', 'yes', 'y', 'si', 'sí', 's', 'x', 'verdadero' => true,
                '0', 'false', 'no', 'n', 'falso' => false,
                default => null,
            },
        };
    }

    private function parseNumber(string $value): int|float|null
    {
        // "1.234" can be a thousand or a decimal: better to reject it than to guess.
        $ambiguous = preg_match('/\A-?[1-9]\d{0,2}[.,]\d{3}\z/', $value) === 1;

        if ($ambiguous || preg_match('/\A-?\d{1,12}([.,]\d{1,6})?\z/', $value) !== 1) {
            return null;
        }

        $value = str_replace(',', '.', $value);

        return str_contains($value, '.') ? (float) $value : (int) $value;
    }

    private function parseDate(string $value, string $order): ?string
    {
        // Spreadsheets often add the time.
        $date = preg_replace('/[ T]\d{1,2}:\d{2}.*\z/s', '', $value);

        if (preg_match('/\A(\d{4})-(\d{1,2})-(\d{1,2})\z/', (string) $date, $match) === 1) {
            [, $year, $month, $day] = $match;
        } elseif (preg_match('#\A(\d{1,2})[/.-](\d{1,2})[/.-](\d{4})\z#', (string) $date, $match) === 1) {
            [, $first, $second, $year] = $match;
            [$day, $month] = $order === 'mdy' ? [$second, $first] : [$first, $second];
        } else {
            return null;
        }

        return checkdate((int) $month, (int) $day, (int) $year) && (int) $year >= 1000
            ? CarbonImmutable::createStrict((int) $year, (int) $month, (int) $day)->toDateString()
            : null;
    }
}
