<?php

namespace App\Campaigns;

use App\Enums\CampaignProblem;
use App\Enums\CampaignStatus;
use App\Enums\RecipientStatus;
use App\Enums\SendingStatus;
use App\Jobs\PrepareCampaign;
use App\Mail\Providers\ProviderFactory;
use App\Models\Campaign;
use App\Models\CampaignRecipient;
use App\Models\SendingDomain;
use App\Models\Team;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Every change of status of a campaign. Each one is a conditional update, so
 * two people pressing buttons at once cannot leave it in a strange state.
 */
class CampaignControl
{
    public function __construct(private Audience $audience, private ProviderFactory $providers) {}

    /** What is missing to send, or null when it is ready. */
    public function problem(Campaign $campaign): ?CampaignProblem
    {
        $team = Team::findOrFail($campaign->team_id);

        return match (true) {
            $campaign->subject === '' || $campaign->from_name === '' || $campaign->from_email === '' || $campaign->audience_type === null => CampaignProblem::Incomplete,
            $team->sending_status !== SendingStatus::Active => CampaignProblem::NotAllowed,
            blank($team->postal_address) => CampaignProblem::NoPostalAddress,
            $this->providers->current() === null => CampaignProblem::NoProvider,
            ! $this->hasDomain($campaign) => CampaignProblem::NoDomain,
            ! $this->audience->query($campaign->audience_type, $campaign->audience_id)?->exists() => CampaignProblem::NoAudience,
            default => null,
        };
    }

    /** It can be lost at any time, and another company can verify it. */
    public function hasDomain(Campaign $campaign): bool
    {
        return SendingDomain::whereNotNull('verified_at')->where('name', $campaign->fromDomain())->exists();
    }

    public function start(Campaign $campaign): bool
    {
        $changed = $this->change($campaign, [CampaignStatus::Draft, CampaignStatus::Scheduled], CampaignStatus::Preparing, ['problem' => null]);

        if ($changed) {
            PrepareCampaign::dispatch($campaign->team_id, $campaign->id);
        }

        return $changed;
    }

    public function schedule(Campaign $campaign, CarbonImmutable $date): bool
    {
        return $this->change($campaign, [CampaignStatus::Draft], CampaignStatus::Scheduled, ['scheduled_at' => $date, 'problem' => null]);
    }

    /** Back to a draft that can be edited. */
    public function unschedule(Campaign $campaign, ?CampaignProblem $problem = null): bool
    {
        return $this->change($campaign, [CampaignStatus::Scheduled, CampaignStatus::Preparing], CampaignStatus::Draft, ['scheduled_at' => null, 'problem' => $problem]);
    }

    /** Emails already handed to a worker still go out. */
    public function pause(Campaign $campaign, ?CampaignProblem $problem = null): bool
    {
        return $this->change($campaign, [CampaignStatus::Sending], CampaignStatus::Paused, ['problem' => $problem]);
    }

    public function resume(Campaign $campaign): bool
    {
        return $this->change($campaign, [CampaignStatus::Paused], CampaignStatus::Sending, ['problem' => null]);
    }

    public function cancel(Campaign $campaign): bool
    {
        return DB::transaction(function () use ($campaign): bool {
            if (! $this->change($campaign, [CampaignStatus::Sending, CampaignStatus::Paused], CampaignStatus::Cancelled, ['finished_at' => now(), 'problem' => null])) {
                return false;
            }

            $campaign->recipients()
                ->whereIn('status', [RecipientStatus::Pending, RecipientStatus::Queued])
                ->update(['status' => RecipientStatus::Cancelled]);

            return true;
        });
    }

    /**
     * A person decides about the emails that may or may not have been sent.
     *
     * @return int How many changed
     */
    public function resolveUncertain(Campaign $campaign, bool $retry): int
    {
        return DB::transaction(function () use ($campaign, $retry): int {
            // Same order as the worker: first the campaign, then the recipients.
            $status = Campaign::whereKey($campaign->id)->lockForUpdate()->value('status');

            if ($retry && $status === CampaignStatus::Cancelled) {
                return 0;
            }

            $changed = CampaignRecipient::where('campaign_id', $campaign->id)
                ->where('status', RecipientStatus::Uncertain)
                ->update($retry
                    ? ['status' => RecipientStatus::Pending, 'error' => null]
                    : ['status' => RecipientStatus::Sent, 'sent_at' => DB::raw('sending_at')]);

            if ($retry && $changed > 0) {
                $this->change($campaign, [CampaignStatus::Completed], CampaignStatus::Sending, ['finished_at' => null]);
            }

            return $changed;
        });
    }

    /**
     * @param  list<CampaignStatus>  $from
     * @param  array<string, mixed>  $extra
     */
    private function change(Campaign $campaign, array $from, CampaignStatus $to, array $extra = []): bool
    {
        $changed = Campaign::whereKey($campaign->id)->whereIn('status', $from)->update(['status' => $to, ...$extra]) === 1;
        $campaign->refresh();

        return $changed;
    }
}
