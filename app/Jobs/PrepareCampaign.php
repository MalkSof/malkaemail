<?php

namespace App\Jobs;

use App\Campaigns\Audience;
use App\Campaigns\CampaignControl;
use App\Email\EmailCompiler;
use App\Email\InvalidDesign;
use App\Enums\CampaignProblem;
use App\Enums\CampaignStatus;
use App\Models\Campaign;
use App\Models\CampaignLink;
use App\Models\Team;
use App\Tenancy\TeamContext;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;

/**
 * Freezes the content and creates the recipients in one transaction. If the
 * worker dies, the dispatcher queues it again and it starts from zero.
 */
class PrepareCampaign implements ShouldQueue
{
    use Queueable;

    public int $timeout = 300;

    public function __construct(public int $teamId, public int $campaignId)
    {
        $this->onQueue('imports');
    }

    public function handle(TeamContext $context, CampaignControl $control, Audience $audience, EmailCompiler $compiler): void
    {
        $context->run($this->teamId, fn () => DB::transaction(function () use ($control, $audience, $compiler): void {
            $campaign = Campaign::whereKey($this->campaignId)->lockForUpdate()->first();

            if ($campaign?->status !== CampaignStatus::Preparing) {
                return;
            }

            $problem = $control->problem($campaign);

            try {
                $email = $problem === null
                    ? $compiler->compile($campaign->mjml, Team::findOrFail($this->teamId), $campaign->locale, $campaign->preheader)
                    : null;
            } catch (InvalidDesign) {
                $email = null;
                $problem = CampaignProblem::InvalidDesign;
            }

            $contacts = $email === null ? null : $audience->query($campaign->audience_type, $campaign->audience_id);

            if ($email === null || $contacts === null) {
                $control->unschedule($campaign, $problem ?? CampaignProblem::NoAudience);

                return;
            }

            $select = $contacts->select('contacts.id', 'contacts.email_hash')
                ->selectRaw('?::bigint, ?::bigint', [$campaign->team_id, $campaign->id]);
            $count = DB::affectingStatement(
                "INSERT INTO campaign_recipients (contact_id, email_hash, team_id, campaign_id) {$select->toSql()} ON CONFLICT (campaign_id, contact_id) DO NOTHING",
                $select->getBindings(),
            );

            $campaign->forceFill([
                'status' => CampaignStatus::Sending,
                'html' => $this->trackLinks($campaign, $email->html),
                'text' => $email->text,
                'recipients_count' => $count,
                'started_at' => now(),
            ])->save();
        }));
    }

    /** Replaces each address with {{click_ID}}, that becomes a signed link for each person. */
    private function trackLinks(Campaign $campaign, string $html): string
    {
        $links = [];

        return (string) preg_replace_callback('/href="(https?:\/\/[^"]+)"/i', function (array $match) use ($campaign, &$links): string {
            $url = html_entity_decode($match[1], ENT_QUOTES | ENT_HTML5);
            $links[$url] ??= CampaignLink::create(['campaign_id' => $campaign->id, 'url' => $url])->id;

            return "href=\"{{click_{$links[$url]}}}\"";
        }, $html);
    }
}
