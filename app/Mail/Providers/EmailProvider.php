<?php

namespace App\Mail\Providers;

use App\Enums\ProviderCapability;
use App\Mail\OutgoingEmail;
use App\Mail\SendResult;

interface EmailProvider
{
    /** @return list<ProviderCapability> */
    public function capabilities(): array;

    /**
     * Checks credentials and connectivity without sending anything.
     *
     * @throws ProviderException
     */
    public function checkConnection(): void;

    /** Emails per second that the account accepts. */
    public function maxPerSecond(): int;

    /** Calls the provider exactly once and never throws for provider errors. */
    public function send(OutgoingEmail $email): SendResult;
}
