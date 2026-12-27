<?php

namespace App\Enums;

enum SendOutcome: string
{
    /** The provider took responsibility for the message. */
    case Accepted = 'accepted';
    /** The provider refused this message. Retrying will not help. */
    case Rejected = 'rejected';
    /** Certainly not sent (throttled, no connection). Safe to retry. */
    case NotSent = 'not_sent';
    /** It may have been sent. Never retry automatically. */
    case Uncertain = 'uncertain';
}
