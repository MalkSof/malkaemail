<?php

namespace App\Http\Controllers\Campaigns;

use App\Campaigns\CampaignControl;
use App\Enums\AuditAction;
use App\Enums\CampaignProblem;
use App\Enums\SendingStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Campaigns\StartCampaignRequest;
use App\Models\Campaign;
use App\Models\Team;
use App\Services\AuditLogger;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

/** The buttons that move a campaign from one status to another. */
class CampaignActionController extends Controller
{
    public function __construct(private CampaignControl $control, private AuditLogger $audit) {}

    public function start(StartCampaignRequest $request, Team $currentTeam, Campaign $campaign): RedirectResponse
    {
        if ($problem = $this->control->problem($campaign)) {
            throw ValidationException::withMessages(['campaign' => $problem->label()]);
        }

        $date = $request->validated('scheduled_at');

        return $date === null
            ? $this->done($currentTeam, $campaign, $this->control->start($campaign), AuditAction::CampaignStarted, __('The campaign is starting.'))
            : $this->done($currentTeam, $campaign, $this->control->schedule($campaign, CarbonImmutable::parse($date)->utc()), AuditAction::CampaignScheduled, __('Campaign scheduled.'));
    }

    public function unschedule(Team $currentTeam, Campaign $campaign): RedirectResponse
    {
        Gate::authorize('sendCampaigns', $currentTeam);

        return $this->done($currentTeam, $campaign, $this->control->unschedule($campaign), AuditAction::CampaignUnscheduled, __('It is a draft again.'));
    }

    public function pause(Team $currentTeam, Campaign $campaign): RedirectResponse
    {
        Gate::authorize('sendCampaigns', $currentTeam);

        return $this->done($currentTeam, $campaign, $this->control->pause($campaign), AuditAction::CampaignPaused, __('Paused. Emails that were already leaving will arrive.'));
    }

    public function resume(Team $currentTeam, Campaign $campaign): RedirectResponse
    {
        Gate::authorize('sendCampaigns', $currentTeam);

        $problem = match (true) {
            $currentTeam->sending_status !== SendingStatus::Active => CampaignProblem::NotAllowed,
            ! $this->control->hasDomain($campaign) => CampaignProblem::NoDomain,
            default => null,
        };

        if ($problem !== null) {
            Inertia::flash('toast', ['type' => 'error', 'message' => $problem->label()]);

            return back();
        }

        return $this->done($currentTeam, $campaign, $this->control->resume($campaign), AuditAction::CampaignResumed, __('The campaign continues.'));
    }

    public function cancel(Team $currentTeam, Campaign $campaign): RedirectResponse
    {
        Gate::authorize('sendCampaigns', $currentTeam);

        return $this->done($currentTeam, $campaign, $this->control->cancel($campaign), AuditAction::CampaignCancelled, __('Campaign cancelled.'));
    }

    public function resolve(Request $request, Team $currentTeam, Campaign $campaign): RedirectResponse
    {
        Gate::authorize('sendCampaigns', $currentTeam);

        $retry = $request->validate(['action' => ['required', 'in:sent,retry']])['action'] === 'retry';
        $changed = $this->control->resolveUncertain($campaign, $retry);

        return $this->done($currentTeam, $campaign, $changed > 0, AuditAction::UncertainResolved, __('Done.'), ($retry ? 'retry' : 'sent').": {$changed}");
    }

    private function done(Team $team, Campaign $campaign, bool $changed, AuditAction $action, string $message, string $detail = ''): RedirectResponse
    {
        if ($changed) {
            $this->audit->record($action, $team, properties: ['summary' => trim("{$campaign->name} {$detail}")]);
        }

        Inertia::flash('toast', $changed
            ? ['type' => 'success', 'message' => $message]
            : ['type' => 'error', 'message' => __('The campaign had already changed. Check its status.')]);

        return to_route('campaigns.show', [$team, $campaign]);
    }
}
