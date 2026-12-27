<?php

namespace App\Enums;

/** Whether a company may send campaigns. The administrator decides. */
enum SendingStatus: string
{
    case Active = 'active';
    case Pending = 'pending';
    case Suspended = 'suspended';

    public function label(): string
    {
        return match ($this) {
            self::Active => __('Approved'),
            self::Pending => __('Waiting for approval'),
            self::Suspended => __('Suspended'),
        };
    }
}
