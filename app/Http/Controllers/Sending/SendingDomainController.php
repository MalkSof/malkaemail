<?php

namespace App\Http\Controllers\Sending;

use App\Enums\AuditAction;
use App\Enums\SendOutcome;
use App\Http\Controllers\Controller;
use App\Http\Requests\Sending\StoreDomainRequest;
use App\Mail\Domains\DomainService;
use App\Mail\OutgoingEmail;
use App\Mail\Providers\ProviderException;
use App\Mail\Providers\ProviderFactory;
use App\Models\SendingDomain;
use App\Models\Team;
use App\Services\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Inertia\Inertia;

class SendingDomainController extends Controller
{
    public function __construct(private AuditLogger $audit, private DomainService $domains) {}

    public function store(StoreDomainRequest $request, Team $team): RedirectResponse
    {
        $domain = SendingDomain::create([...$request->validated(), 'ownership_token' => Str::random(40)]);
        $this->audit->record(AuditAction::DomainAdded, $team, properties: ['summary' => $domain->name]);

        return $this->runCheck($team, $domain, __('Domain added. Publish these records in your DNS.'));
    }

    public function check(Team $team, SendingDomain $domain): RedirectResponse
    {
        Gate::authorize('manageSending', $team);

        return $this->runCheck($team, $domain, __('Domain checked.'));
    }

    /** Sends to the person who asks, never to an address they type. */
    public function test(Request $request, Team $team, SendingDomain $domain, ProviderFactory $providers): RedirectResponse
    {
        Gate::authorize('manageSending', $team);
        abort_if($domain->verified_at === null, 422, __('Verify the domain first.'));

        $text = __('If you are reading this, :domain is ready to send with Malka Mail.', ['domain' => $domain->name]);
        $result = $providers->current()?->send(new OutgoingEmail(
            fromEmail: "test@{$domain->name}",
            fromName: $team->name,
            to: $request->user()->email,
            subject: __('Malka Mail test'),
            html: '<p>'.e($text).'</p>',
            text: $text,
        ));

        return $this->back($team, $result?->outcome === SendOutcome::Accepted
            ? ['type' => 'success', 'message' => __('Test sent to :email.', ['email' => $request->user()->email])]
            : ['type' => 'error', 'message' => __('The provider did not confirm the test email.')]);
    }

    public function destroy(Team $team, SendingDomain $domain): RedirectResponse
    {
        Gate::authorize('manageSending', $team);

        $this->domains->delete($domain);
        $this->audit->record(AuditAction::DomainRemoved, $team, properties: ['summary' => $domain->name]);

        return $this->back($team, ['type' => 'success', 'message' => __('Domain removed.')]);
    }

    private function runCheck(Team $team, SendingDomain $domain, string $message): RedirectResponse
    {
        $wasVerified = $domain->verified_at !== null;

        try {
            $this->domains->check($domain);
        } catch (ProviderException $e) {
            return $this->back($team, ['type' => 'error', 'message' => $e->getMessage()]);
        }

        if (! $wasVerified && $domain->verified_at !== null) {
            $this->audit->record(AuditAction::DomainVerified, $team, properties: ['summary' => $domain->name]);
            $message = __('Domain verified. You can send from it.');
        }

        return $this->back($team, ['type' => 'success', 'message' => $message]);
    }

    /** @param array{type: string, message: string} $toast */
    private function back(Team $team, array $toast): RedirectResponse
    {
        Inertia::flash('toast', $toast);

        return to_route('teams.sending', $team);
    }
}
