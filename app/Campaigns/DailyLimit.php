<?php

namespace App\Campaigns;

use App\Models\Team;
use Illuminate\Support\Facades\DB;

/** Emails per day of each company, in UTC. PostgreSQL keeps the count. */
class DailyLimit
{
    /** The largest integer of PostgreSQL. */
    private const NO_LIMIT = 2_147_483_647;

    public static function of(Team $team): ?int
    {
        return $team->daily_limit ?? config('malka.daily_limit');
    }

    public static function usedToday(int $teamId): int
    {
        return (int) DB::table('daily_usage')->where('team_id', $teamId)->where('date', self::today())->value('sent');
    }

    /** Takes one place, or returns false when there are none left. */
    public static function take(int $teamId, ?int $limit): bool
    {
        return $limit !== 0 && DB::affectingStatement(
            'INSERT INTO daily_usage (team_id, date, sent) VALUES (?, ?, 1)
            ON CONFLICT (team_id, date) DO UPDATE SET sent = daily_usage.sent + 1 WHERE daily_usage.sent < ?',
            [$teamId, self::today(), $limit ?? self::NO_LIMIT],
        ) === 1;
    }

    /** The email was certainly not sent. */
    public static function giveBack(int $teamId): void
    {
        DB::table('daily_usage')->where('team_id', $teamId)->where('date', self::today())->where('sent', '>', 0)->decrement('sent');
    }

    private static function today(): string
    {
        return now('UTC')->toDateString();
    }
}
