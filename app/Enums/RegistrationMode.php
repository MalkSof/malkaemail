<?php

namespace App\Enums;

enum RegistrationMode: string
{
    case Open = 'open';
    case Invite = 'invite';
    case Closed = 'closed';

    public static function current(): self
    {
        return self::from(config()->string('malka.registration'));
    }
}
