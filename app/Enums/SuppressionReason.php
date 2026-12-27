<?php

namespace App\Enums;

enum SuppressionReason: string
{
    case Unsubscribed = 'unsubscribed';
    case Complaint = 'complaint';
    case Bounce = 'bounce';
    case Manual = 'manual';

    public function label(): string
    {
        return match ($this) {
            self::Unsubscribed => __('Unsubscribed'),
            self::Complaint => __('Marked as spam'),
            self::Bounce => __('Bounced'),
            self::Manual => __('Blocked by the company'),
        };
    }

    /** What the person decided cannot be undone by the company. */
    public function decidedByContact(): bool
    {
        return $this === self::Unsubscribed || $this === self::Complaint;
    }
}
