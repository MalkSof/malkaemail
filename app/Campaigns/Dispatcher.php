<?php

namespace App\Campaigns;

use App\Enums\CampaignStatus;
use App\Enums\RecipientStatus;
use App\Enums\SendingStatus;
use App\Jobs\PrepareCampaign;
use App\Jobs\SendCampaignEmail;
use App\Mail\Providers\ProviderFactory;
use App\Models\Campaign;
use App\Models\Team;
use App\Tenancy\TeamContext;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;

/**
 * Decides what is sent next. It only queues what the provider can take in a few
 * seconds and gives each company its turn: a campaign of 500,000 does not
 * block one of 200.
 *
 * Works across companies, so it uses the query builder with explicit filters.
 */
class Dispatcher
{
    private const SECONDS_AHEAD = 5;

    /** A lost queue. These emails never reached the provider. */
    private const QUEUED_MINUTES = 10;

    /** Much longer than the time limit of the job. */
    private const SENDING_MINUTES = 5;

    public function __construct(
        private TeamContext $context,
        private SendingChannel $channel,
        private ProviderFactory $providers,
        private CampaignControl $control,
    ) {}

    /** @return int How many emails were queued */
    public function tick(): int
    {
        $this->startScheduled();

        $companies = DB::table('campaigns')
            ->join('teams', 'teams.id', '=', 'campaigns.team_id')
            ->where('campaigns.status', CampaignStatus::Sending->value)
            ->where('teams.sending_status', SendingStatus::Active->value)
            ->whereNull('teams.deleted_at')
            ->distinct()
            ->pluck('campaigns.team_id');

        return $companies
            ->reject($this->channel->isOnHold(...))
            ->groupBy(fn (int $teamId) => $this->channel->key($teamId))
            ->sum($this->fill(...));
    }

    /** Less urgent work: once every several ticks. */
    public function recover(): void
    {
        DB::table('campaign_recipients')
            ->where('status', RecipientStatus::Queued->value)
            ->where('queued_at', '<', now()->subMinutes(self::QUEUED_MINUTES))
            ->update(['status' => RecipientStatus::Pending->value]);

        DB::table('campaign_recipients')
            ->where('status', RecipientStatus::Sending->value)
            ->where('sending_at', '<', now()->subMinutes(self::SENDING_MINUTES))
            ->update(['status' => RecipientStatus::Uncertain->value, 'error' => 'interrupted']);

        DB::table('campaigns')
            ->where('status', CampaignStatus::Preparing->value)
            ->where('updated_at', '<', now()->subMinutes(10))
            ->get(['id', 'team_id'])
            ->each(function (object $campaign): void {
                DB::table('campaigns')->where('id', $campaign->id)->update(['updated_at' => now()]);
                PrepareCampaign::dispatch($campaign->team_id, $campaign->id);
            });

        $this->complete();
    }

    private function complete(): void
    {
        DB::table('campaigns')
            ->where('status', CampaignStatus::Sending->value)
            ->whereNotExists(fn ($query) => $query->selectRaw('1')->from('campaign_recipients')
                ->whereColumn('campaign_id', 'campaigns.id')
                ->whereIn('status', [RecipientStatus::Pending->value, RecipientStatus::Queued->value, RecipientStatus::Sending->value]))
            ->update(['status' => CampaignStatus::Completed->value, 'finished_at' => now(), 'updated_at' => now()]);
    }

    private function startScheduled(): void
    {
        DB::table('campaigns')
            ->where('status', CampaignStatus::Scheduled->value)
            ->where('scheduled_at', '<=', now())
            ->get(['id', 'team_id'])
            ->each(fn (object $row) => $this->context->run($row->team_id, fn () => $this->control->start(Campaign::whereKey($row->id)->firstOrFail())));
    }

    /** @param Collection<int, int> $teams Companies that share a provider account */
    private function fill(Collection $teams): int
    {
        $rate = $this->context->run((int) $teams->first(), fn () => $this->providers->current()?->maxPerSecond());

        if ($rate === null) {
            // The worker pauses the campaign and explains why.
            $rate = 1;
        }

        $inFlight = DB::table('campaign_recipients')
            ->where('status', RecipientStatus::Queued->value)
            ->whereIn('team_id', $teams)
            ->groupBy('team_id')
            ->selectRaw('team_id, count(*) AS total')
            ->pluck('total', 'team_id');
        $free = $rate * self::SECONDS_AHEAD - (int) $inFlight->sum();
        $queued = 0;

        // Random, so the first ones are not always the same when there is little room.
        foreach ($teams->shuffle()->values() as $position => $teamId) {
            $share = (int) ceil(($free - $queued) / ($teams->count() - $position));

            if ($share <= 0) {
                break;
            }

            $queued += $this->queue($teamId, $share, (int) ($inFlight[$teamId] ?? 0));
        }

        return $queued;
    }

    private function queue(int $teamId, int $share, int $inFlight): int
    {
        $limit = DailyLimit::of(Team::findOrFail($teamId));

        if ($limit !== null) {
            $share = min($share, $limit - DailyLimit::usedToday($teamId) - $inFlight);
        }

        if ($share <= 0) {
            return 0;
        }

        $ids = array_column(DB::select(
            "UPDATE campaign_recipients SET status = 'queued', queued_at = ?
            WHERE id IN (
                SELECT r.id FROM campaign_recipients r
                JOIN campaigns c ON c.id = r.campaign_id
                WHERE r.team_id = ? AND c.status = 'sending' AND r.status = 'pending'
                -- One that always fails does not go first again.
                ORDER BY r.attempts, r.campaign_id, r.id
                LIMIT ?
                FOR UPDATE OF r SKIP LOCKED
            )
            RETURNING id",
            [now(), $teamId, $share],
        ), 'id');

        Queue::bulk(array_map(fn (int $id) => new SendCampaignEmail($teamId, $id), $ids), queue: 'sending');

        return count($ids);
    }
}
