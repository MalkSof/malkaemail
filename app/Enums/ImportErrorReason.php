<?php

namespace App\Enums;

enum ImportErrorReason: string
{
    case InvalidEmail = 'invalid_email';
    case InvalidValue = 'invalid_value';
    case Duplicate = 'duplicate';
    case Suppressed = 'suppressed';

    public function label(?string $detail = null): string
    {
        return match ($this) {
            self::InvalidEmail => __('Invalid email'),
            self::InvalidValue => __('Invalid value in ":field"', ['field' => (string) $detail]),
            self::Duplicate => __('Repeated in the file'),
            self::Suppressed => __('Unsubscribed or blocked'),
        };
    }
}
