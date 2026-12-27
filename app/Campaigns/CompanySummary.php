<?php

namespace App\Campaigns;

use App\Enums\SendingStatus;
use App\Mail\Providers\ProviderFactory;
use App\Models\Campaign;
use App\Models\CampaignRecipient;
use App\Models\Contact;
use App\Models\SendingDomain;
use App\Models\Team;
use App\Models\User;
use Illuminate\Support\Facades\Gate;

/** What the first page shows about the active team. */
class CompanySummary
{
    public function __construct(private ProviderFactory $providers, private Reputation $reputation, private CampaignReport $report) {}

    /** @return array<string, mixed> */
    public function of(Team $team, User $user): array
    {
        $contacts = Contact::mailable()->count();
        $campaigns = Campaign::latest('updated_at')->limit(5)->get();
        $counts = $this->report->counts($campaigns->modelKeys());

        return [
            'notice' => $this->notice($team),
            'steps' => $this->steps($team, $contacts > 0),
            'canManageSending' => Gate::forUser($user)->allows('manageSending', $team),
            'numbers' => ['contacts' => $contacts, ...$this->lastDays()],
            'campaigns' => $campaigns->map(fn (Campaign $campaign) => [...$campaign->summary(), 'counts' => $counts[$campaign->id]]),
        ];
    }

    private function notice(Team $team): ?string
    {
        $numbers = $this->reputation->of(collect([$team]))[$team->id];
        $text = match (true) {
            $team->sending_status === SendingStatus::Pending => __('Your company is waiting for approval. Meanwhile you can prepare everything.'),
            $team->sending_status === SendingStatus::Suspended => __('Sending is suspended. :reason', ['reason' => (string) $team->sendingStatusReason()]),
            $this->reputation->isAtRisk($numbers) => __('Too many of your emails bounce or are marked as spam. Clean your list: your next emails may not arrive.'),
            default => null,
        };

        return is_string($text) ? $text : null;
    }

    /** @return array<string, bool>|null Null when everything is done */
    private function steps(Team $team, bool $hasContacts): ?array
    {
        $steps = [
            ...($this->providers->teamsBringTheirOwn() ? ['provider' => $this->providers->current() !== null] : []),
            'domain' => SendingDomain::whereNotNull('verified_at')->exists(),
            'address' => filled($team->postal_address),
            'contacts' => $hasContacts,
            'campaign' => Campaign::whereNotNull('started_at')->exists(),
        ];

        return in_array(false, $steps, true) ? $steps : null;
    }

    /** @return array{sent: int, opened: int, clicked: int} */
    private function lastDays(): array
    {
        $row = CampaignRecipient::query()->toBase()
            ->where('sent_at', '>=', now()->subDays(30))
            ->selectRaw('count(*) AS sent, count(opened_at) AS opened, count(clicked_at) AS clicked')
            ->first();

        return ['sent' => (int) $row?->sent, 'opened' => (int) $row?->opened, 'clicked' => (int) $row?->clicked];
    }
}
