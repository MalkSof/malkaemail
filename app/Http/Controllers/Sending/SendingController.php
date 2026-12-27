<?php

namespace App\Http\Controllers\Sending;

use App\Http\Controllers\Controller;
use App\Mail\Providers\ProviderFactory;
use App\Models\ProviderConnection;
use App\Models\SendingDomain;
use App\Models\Team;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class SendingController extends Controller
{
    public function __invoke(Team $team, ProviderFactory $providers): Response
    {
        Gate::authorize('manageSending', $team);

        $provider = $providers->current();

        return Inertia::render('teams/Sending', [
            'team' => $team->only('name', 'slug'),
            'ownProvider' => $providers->teamsBringTheirOwn(),
            'connection' => $providers->teamsBringTheirOwn() ? ProviderConnection::first()?->summary() : null,
            'capabilities' => $provider?->capabilities(),
            'domains' => SendingDomain::orderBy('name')->get()->map(fn (SendingDomain $domain): array => [
                'id' => $domain->id,
                'name' => $domain->name,
                'verified' => $domain->verified_at !== null,
                'ownershipVerified' => $domain->ownership_verified,
                'dkimVerified' => $domain->dkim_verified,
                'dmarcFound' => $domain->dmarc_found,
                'inConflict' => $domain->in_conflict,
                'dkimSelector' => $domain->dkim_selector,
                'checkedAt' => $domain->checked_at?->toISOString(),
                'records' => [
                    ['type' => 'TXT', 'name' => $domain->ownershipRecordName(), 'value' => $domain->ownershipRecordValue(), 'purpose' => 'ownership'],
                    ...$domain->provider_records,
                    ['type' => 'TXT', 'name' => "_dmarc.{$domain->name}", 'value' => 'v=DMARC1; p=none', 'purpose' => 'dmarc'],
                ],
            ]),
        ]);
    }
}
