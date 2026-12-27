<?php

namespace App\Campaigns;

use App\Enums\CampaignProblem;
use App\Enums\SendingStatus;
use App\Models\Team;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Bounces and complaints of the last 30 days. Too many harm the delivery of
 * every company that shares the server.
 *
 * Works across companies, so it uses the query builder with explicit filters.
 */
class Reputation
{
    private const DAYS = 30;

    /** One or two complaints can be bad luck. */
    private const MIN_COMPLAINTS = 3;

    /**
     * @param  Collection<int, Team>  $teams
     * @return array<int, array{sent: int, bounced: int, complained: int}>
     */
    public function of(Collection $teams): array
    {
        $rows = $teams->isEmpty() ? collect() : DB::table('campaign_recipients')
            ->join('teams', 'teams.id', '=', 'campaign_recipients.team_id')
            ->whereIn('campaign_recipients.team_id', $teams->pluck('id'))
            ->where('sent_at', '>=', now()->subDays(self::DAYS))
            ->whereRaw('sent_at >= coalesce(teams.reputation_since, sent_at)')
            ->groupBy('campaign_recipients.team_id')
            ->selectRaw("campaign_recipients.team_id, count(*) AS sent,
                count(*) FILTER (WHERE bounce_type = 'permanent') AS bounced,
                count(complained_at) AS complained")
            ->get()->keyBy('team_id');

        return $teams->mapWithKeys(fn (Team $team) => [$team->id => [
            'sent' => (int) ($rows[$team->id]->sent ?? 0),
            'bounced' => (int) ($rows[$team->id]->bounced ?? 0),
            'complained' => (int) ($rows[$team->id]->complained ?? 0),
        ]])->all();
    }

    /**
     * Why the company must stop, or null.
     *
     * @param  array{sent: int, bounced: int, complained: int}  $numbers
     */
    public function problem(array $numbers): ?CampaignProblem
    {
        return match (true) {
            $numbers['complained'] >= self::MIN_COMPLAINTS && $this->exceeds($numbers['complained'], $numbers['sent'], config('malka.max_complaints')) => CampaignProblem::Complaints,
            $this->exceeds($numbers['bounced'], $numbers['sent'], config('malka.max_bounces')) => CampaignProblem::Bounces,
            default => null,
        };
    }

    /**
     * From half of the limit of bounces: still in time to clean the list.
     *
     * @param  array{sent: int, bounced: int, complained: int}  $numbers
     */
    public function isAtRisk(array $numbers): bool
    {
        $limit = config('malka.max_bounces');

        return $this->problem($numbers) !== null
            || ($limit !== null && $this->exceeds($numbers['bounced'], $numbers['sent'], $limit / 2));
    }

    /** @return list<int> Companies that must stop */
    public function toSuspend(): array
    {
        if (config('malka.auto_suspend') !== true) {
            return [];
        }

        // Events arrive up to some days after the campaign.
        $teams = Team::query()
            ->where('sending_status', SendingStatus::Active)
            ->whereIn('id', DB::table('campaign_recipients')->where('sent_at', '>=', now()->subDays(3))->distinct()->select('team_id'))
            ->get();

        return array_keys(array_filter($this->of($teams), fn (array $numbers) => $this->problem($numbers) !== null));
    }

    private function exceeds(int $part, int $total, ?float $percent): bool
    {
        return $percent !== null && $total >= config()->integer('malka.reputation_min_sent') && $part * 100 >= $total * $percent;
    }
}
