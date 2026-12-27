<?php

namespace App\Console\Commands;

use App\Campaigns\Dispatcher;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Sleep;

/**
 * Runs once a minute and works during that minute, second by second. The lock
 * belongs to the database connection: if the process dies, it is released.
 */
class SendCampaignsCommand extends Command
{
    private const LOCK = 7_265_001;

    protected $signature = 'malka:send-campaigns {--seconds=58 : How long to work}';

    protected $description = 'Queue the emails of the active campaigns';

    public function handle(Dispatcher $dispatcher): int
    {
        if (! DB::scalar('SELECT pg_try_advisory_lock(?)', [self::LOCK])) {
            return self::SUCCESS;
        }

        try {
            $end = now()->addSeconds((int) $this->option('seconds'));

            for ($tick = 0; now()->lessThan($end); $tick++) {
                if ($tick % 5 === 0) {
                    $dispatcher->recover();
                }

                $dispatcher->tick();
                Sleep::for(1)->second();
            }
        } finally {
            DB::scalar('SELECT pg_advisory_unlock(?)', [self::LOCK]);
        }

        return self::SUCCESS;
    }
}
