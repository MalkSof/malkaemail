<?php

namespace App\Http\Controllers\Campaigns;

use App\Campaigns\Audience;
use App\Campaigns\CampaignControl;
use App\Campaigns\CampaignReport;
use App\Email\Personalizer;
use App\Email\Starters;
use App\Enums\AuditAction;
use App\Enums\CampaignStatus;
use App\Enums\ProviderCapability;
use App\Http\Controllers\Controller;
use App\Http\Requests\Campaigns\StoreCampaignRequest;
use App\Http\Requests\Campaigns\UpdateCampaignRequest;
use App\Mail\Providers\ProviderFactory;
use App\Models\Campaign;
use App\Models\CampaignRecipient;
use App\Models\ContactList;
use App\Models\Segment;
use App\Models\SendingDomain;
use App\Models\Tag;
use App\Models\Team;
use App\Models\Template;
use App\Services\AuditLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class CampaignController extends Controller
{
    public function __construct(private AuditLogger $audit) {}

    public function index(Request $request, Team $currentTeam, CampaignReport $report): Response
    {
        Gate::authorize('viewCampaigns', $currentTeam);

        $campaigns = Campaign::latest('id')->select(['id', 'team_id', 'name', 'subject', 'status', 'problem', 'recipients_count', 'scheduled_at', 'started_at', 'updated_at'])->paginate(25);
        $counts = $report->counts($campaigns->getCollection()->modelKeys());

        return Inertia::render('campaigns/Index', [
            'campaigns' => $campaigns->through(fn (Campaign $campaign): array => [
                ...$campaign->summary(),
                'counts' => $counts[$campaign->id],
            ]),
            'templates' => Template::orderBy('name')->get(['id', 'name']),
            'starters' => Starters::options(),
            'canManage' => $request->user()->can('manageCampaigns', $currentTeam),
        ]);
    }

    public function store(StoreCampaignRequest $request, Team $currentTeam): RedirectResponse
    {
        $domain = SendingDomain::whereNotNull('verified_at')->orderBy('id')->value('name');

        return $this->created($currentTeam, Campaign::create([
            'user_id' => $request->user()->id,
            'name' => $request->validated('name'),
            'mjml' => $request->mjml(),
            'locale' => app()->getLocale(),
            'from_name' => mb_substr($currentTeam->name, 0, 100),
            'from_email' => $domain === null ? '' : "hola@{$domain}",
        ]));
    }

    public function show(Request $request, Team $currentTeam, Campaign $campaign, CampaignReport $report, CampaignControl $control, Audience $audience, ProviderFactory $providers): Response
    {
        Gate::authorize('viewCampaigns', $currentTeam);

        if ($campaign->status === CampaignStatus::Draft && $request->user()->can('manageCampaigns', $currentTeam)) {
            return $this->editor($request, $currentTeam, $campaign, $control);
        }

        $filter = $request->string('people')->toString();
        $people = $report->recipients($campaign, $filter)?->orderBy('id')->paginate(50)->withQueryString();

        return Inertia::render('campaigns/Show', [
            'campaign' => [
                ...$campaign->summary(),
                'problemLabel' => $campaign->problem?->label(),
                'preheader' => $campaign->preheader,
                'from' => "{$campaign->from_name} <{$campaign->from_email}>",
                'audience' => $audience->label($campaign),
                'finishedAt' => $campaign->finished_at?->toISOString(),
            ],
            'counts' => $report->counts([$campaign->id])[$campaign->id],
            'links' => $report->links($campaign),
            'reportsBounces' => in_array(ProviderCapability::BounceEvents, $providers->current()?->capabilities() ?? [], true),
            'filter' => $people === null ? null : $filter,
            'people' => $people?->through(fn (CampaignRecipient $recipient): array => [
                'id' => $recipient->id,
                'contactId' => $recipient->contact?->id,
                'email' => $recipient->contact?->email,
                'detail' => match ($recipient->bounce_type) {
                    'permanent' => __('The address does not exist'),
                    'temporary' => __('Temporary problem'),
                    default => $recipient->error,
                },
            ]),
            'canSend' => $request->user()->can('sendCampaigns', $currentTeam),
            'canManage' => $request->user()->can('manageCampaigns', $currentTeam),
        ]);
    }

    public function update(UpdateCampaignRequest $request, Team $currentTeam, Campaign $campaign): RedirectResponse
    {
        $email = $request->compile($request->validated('preheader'));

        // Conditional: somebody may have just started it.
        $saved = Campaign::whereKey($campaign->id)->where('status', CampaignStatus::Draft)->update([
            ...$request->attributesToSave($email->mjml), 'locale' => app()->getLocale(), 'problem' => null,
        ]) === 1;

        if (! $saved) {
            Inertia::flash('toast', ['type' => 'error', 'message' => __('It can no longer be edited.')]);

            return to_route('campaigns.show', [$currentTeam, $campaign]);
        }

        $this->audit->record(AuditAction::CampaignUpdated, $currentTeam, properties: ['summary' => $request->validated('name')]);
        Inertia::flash('toast', $email->isClippedByGmail()
            ? ['type' => 'warning', 'message' => __('Saved, but it is so long that Gmail will cut it. Shorten it.')]
            : ['type' => 'success', 'message' => __('Changes saved.')]);

        return to_route('campaigns.show', [$currentTeam, $campaign]);
    }

    public function duplicate(Request $request, Team $currentTeam, Campaign $campaign): RedirectResponse
    {
        Gate::authorize('manageCampaigns', $currentTeam);

        return $this->created($currentTeam, Campaign::create([
            ...$campaign->only('subject', 'preheader', 'from_name', 'from_email', 'reply_to', 'locale', 'mjml', 'audience_type', 'audience_id'),
            'user_id' => $request->user()->id,
            'name' => mb_substr(__('Copy of :name', ['name' => $campaign->name]), 0, 100),
        ]));
    }

    /** Only drafts: the rest is the record of what was sent. */
    public function destroy(Team $currentTeam, Campaign $campaign): RedirectResponse
    {
        Gate::authorize('manageCampaigns', $currentTeam);

        if (Campaign::whereKey($campaign->id)->where('status', CampaignStatus::Draft)->delete() === 1) {
            $this->audit->record(AuditAction::CampaignDeleted, $currentTeam, properties: ['summary' => $campaign->name]);
            Inertia::flash('toast', ['type' => 'success', 'message' => __('Campaign deleted.')]);
        }

        return to_route('campaigns.index', $currentTeam);
    }

    public function audienceCount(Request $request, Team $currentTeam, Audience $audience): JsonResponse
    {
        Gate::authorize('manageCampaigns', $currentTeam);

        $data = $request->validate(['type' => ['required', 'string'], 'id' => ['nullable', 'integer']]);

        return response()->json(['count' => $audience->query($data['type'], $data['id'] ?? null)?->count() ?? 0]);
    }

    private function editor(Request $request, Team $team, Campaign $campaign, CampaignControl $control): Response
    {
        $missing = $control->problem($campaign);
        $problem = $campaign->problem ?? $missing;

        return Inertia::render('campaigns/Edit', [
            'campaign' => [
                ...$campaign->only('id', 'name', 'subject', 'preheader', 'from_name', 'from_email', 'reply_to', 'audience_type', 'audience_id', 'mjml'),
                'problem' => $problem,
                'problemLabel' => $problem?->label(),
                'ready' => $missing === null,
            ],
            'variables' => Personalizer::variables(),
            'domains' => SendingDomain::whereNotNull('verified_at')->orderBy('name')->pluck('name'),
            'audiences' => [
                'list' => ContactList::orderBy('name')->get(['id', 'name']),
                'tag' => Tag::orderBy('name')->get(['id', 'name']),
                'segment' => Segment::orderBy('name')->get(['id', 'name']),
            ],
            'canSend' => $request->user()->can('sendCampaigns', $team),
        ]);
    }

    private function created(Team $team, Campaign $campaign): RedirectResponse
    {
        $this->audit->record(AuditAction::CampaignCreated, $team, properties: ['summary' => $campaign->name]);

        return to_route('campaigns.show', [$team, $campaign]);
    }
}
