<?php

namespace App\Enums;

enum ProviderType: string
{
    case Ses = 'ses';
    case Smtp = 'smtp';
    case Fake = 'fake';

    public function label(): string
    {
        return match ($this) {
            self::Ses => 'Amazon SES',
            self::Smtp => 'SMTP',
            self::Fake => 'Fake',
        };
    }
}
