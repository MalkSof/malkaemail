<?php

namespace App\Jobs;

use App\Mail\Providers\ProviderFactory;
use App\Tenancy\TeamContext;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/** Tells Amazon whether a company may send. */
class SyncSesTenant implements ShouldQueue
{
    use Queueable;

    public int $tries = 5;

    public int $backoff = 60;

    public function __construct(public int $teamId)
    {
        $this->afterCommit();
    }

    public function handle(TeamContext $context, ProviderFactory $providers): void
    {
        $context->run($this->teamId, fn () => $providers->tenant()?->sync());
    }
}
