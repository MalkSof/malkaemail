<?php

namespace App\Enums;

enum CampaignStatus: string
{
    case Draft = 'draft';
    case Scheduled = 'scheduled';
    /** The content is being frozen and the recipients created. */
    case Preparing = 'preparing';
    case Sending = 'sending';
    case Paused = 'paused';
    case Completed = 'completed';
    case Cancelled = 'cancelled';

    public function label(): string
    {
        return match ($this) {
            self::Draft => __('Draft'),
            self::Scheduled => __('Scheduled'),
            self::Preparing => __('Preparing'),
            self::Sending => __('Sending'),
            self::Paused => __('Paused'),
            self::Completed => __('Sent'),
            self::Cancelled => __('Cancelled'),
        };
    }

    public function isEditable(): bool
    {
        return $this === self::Draft;
    }

    /** Whether recipients exist, so there is something to report. */
    public function hasStarted(): bool
    {
        return in_array($this, [self::Sending, self::Paused, self::Completed, self::Cancelled], true);
    }
}
