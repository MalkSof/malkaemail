<?php

namespace App\Mail;

use App\Enums\SendOutcome;

final readonly class SendResult
{
    public function __construct(
        public SendOutcome $outcome,
        public ?string $messageId = null,
        public ?string $error = null,
    ) {}
}
