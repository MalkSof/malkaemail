<?php

namespace App\Enums;

enum RecipientStatus: string
{
    case Pending = 'pending';
    /** In the queue. The provider was not called: safe to go back to pending. */
    case Queued = 'queued';
    /** Reserved by a worker. The provider may have been called. */
    case Sending = 'sending';
    case Sent = 'sent';
    case Failed = 'failed';
    /** Nobody knows whether it was sent. A person decides. */
    case Uncertain = 'uncertain';
    /** Unsubscribed, blocked or deleted before its turn. */
    case Skipped = 'skipped';
    case Cancelled = 'cancelled';
}
