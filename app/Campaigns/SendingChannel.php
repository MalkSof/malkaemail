<?php

namespace App\Campaigns;

use App\Mail\Providers\ProviderFactory;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Sleep;

/**
 * The provider account that a company uses: its own, or the shared one. The
 * speed limit belongs to the account, not to the campaign.
 *
 * The counters live in the cache (Redis in production). When it does not
 * answer, an exception stops the sending.
 */
class SendingChannel
{
    /** Waits grow until about 15 minutes in total. Then the campaign is paused. */
    private const HOLDS = [5, 10, 20, 40, 80, 160, 300, 300];

    public function __construct(private ProviderFactory $providers) {}

    public function key(int $teamId): string
    {
        return $this->providers->teamsBringTheirOwn() ? "team-{$teamId}" : 'platform';
    }

    /** Waits for a free place in the current second. False when there is none soon. */
    public function waitForTurn(string $key, int $perSecond, int $maxSeconds = 5): bool
    {
        $deadline = microtime(true) + $maxSeconds;

        do {
            $now = microtime(true);

            // Atomic: the number says who arrived first.
            if (RateLimiter::hit("send:{$key}:".(int) $now, 5) <= $perSecond) {
                return true;
            }

            Sleep::for((int) ((floor($now) + 1 - $now) * 1_000_000) + random_int(0, 20_000))->microseconds();
        } while (microtime(true) < $deadline);

        return false;
    }

    public function isOnHold(int $teamId): bool
    {
        return Cache::has("send-hold:{$teamId}");
    }

    /**
     * The provider did not take the email for a reason that affects the whole
     * company. Each one waits on its own, even in a shared account: the reason
     * can be the domain or the tenant of only one of them.
     *
     * @return bool Whether it has been failing for too long
     */
    public function hold(int $teamId): bool
    {
        $failures = (int) Cache::get("send-failures:{$teamId}", 0);

        // Several workers fail at once: only the first one counts.
        if (Cache::add("send-hold:{$teamId}", true, self::HOLDS[min($failures, count(self::HOLDS) - 1)])) {
            Cache::put("send-failures:{$teamId}", $failures + 1, 3600);
        }

        return $failures >= count(self::HOLDS);
    }

    /**
     * With their own servers, a very slow one could keep every worker busy. One
     * is always left for the other companies.
     *
     * @param  callable(): void  $callback
     * @return bool False when there was no room
     */
    public function withRoom(int $teamId, callable $callback): bool
    {
        if (! $this->providers->teamsBringTheirOwn()) {
            $callback();

            return true;
        }

        return Cache::funnel("send-room:{$teamId}")
            ->limit(max(1, config()->integer('horizon.defaults.sending.maxProcesses') - 1))
            // More than the time limit of the job, in case its worker dies.
            ->releaseAfter(90)
            ->block(1)
            ->then(function () use ($callback): bool {
                $callback();

                return true;
            }, function () use ($teamId): bool {
                // Its other emails do not wait here again for a while.
                Cache::add("send-hold:{$teamId}", true, 5);

                return false;
            });
    }

    public function works(int $teamId): void
    {
        Cache::forget("send-failures:{$teamId}");
    }
}
