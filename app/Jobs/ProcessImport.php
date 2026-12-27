<?php

namespace App\Jobs;

use App\Contacts\ImportRunner;
use App\Enums\ImportStatus;
use App\Models\Import;
use App\Tenancy\TeamContext;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/** Works for a while and queues itself again, so one large file does not block the rest. */
class ProcessImport implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    /** @var list<int> */
    public array $backoff = [10, 30];

    public function __construct(public int $teamId, public int $importId)
    {
        $this->onQueue('imports');
    }

    public function handle(TeamContext $context, ImportRunner $runner): void
    {
        $context->run($this->teamId, function () use ($runner): void {
            if (! $runner->run($this->importId, maxSeconds: 30)) {
                self::dispatch($this->teamId, $this->importId);
            }
        });
    }

    public function failed(): void
    {
        app(TeamContext::class)->run($this->teamId, fn () => Import::whereKey($this->importId)
            ->where('status', ImportStatus::Processing)
            ->update(['status' => ImportStatus::Failed]));
    }
}
