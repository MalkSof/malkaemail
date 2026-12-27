<?php

namespace App\Enums;

enum ImportStatus: string
{
    case Draft = 'draft';
    case Processing = 'processing';
    case Completed = 'completed';
    case Failed = 'failed';
    case Cancelled = 'cancelled';

    public function label(): string
    {
        return match ($this) {
            self::Draft => __('Not started'),
            self::Processing => __('Importing'),
            self::Completed => __('Completed'),
            self::Failed => __('Interrupted'),
            self::Cancelled => __('Cancelled'),
        };
    }
}
