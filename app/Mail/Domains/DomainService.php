<?php

namespace App\Mail\Domains;

use App\Mail\Providers\EmailProvider;
use App\Mail\Providers\ManagesDomains;
use App\Mail\Providers\ProviderException;
use App\Mail\Providers\ProviderFactory;
use App\Models\SendingDomain;
use App\Net\DnsResolver;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/** Works on the domains of the active team. */
class DomainService
{
    public function __construct(private ProviderFactory $providers, private DnsResolver $dns) {}

    /**
     * Refreshes the DNS records and the verification state.
     *
     * A lookup that fails (null) keeps the previous state: a temporary DNS
     * problem must not stop a company from sending.
     *
     * @throws ProviderException
     */
    public function check(SendingDomain $domain): void
    {
        $provider = $this->providers->current();
        $owned = $this->hasTxt($domain->ownershipRecordName(), fn (string $txt) => trim($txt) === $domain->ownershipRecordValue())
            ?? $domain->ownership_verified;
        $state = $this->providerState($domain, $provider, $owned);
        $dmarc = $this->hasTxt("_dmarc.{$domain->name}", fn (string $txt) => str_starts_with(strtolower($txt), 'v=dmarc1'));

        $domain->provider_records = $state->records;
        $domain->ownership_verified = $owned;
        $domain->dkim_verified = $state->verified ?? $domain->dkim_verified;
        $domain->dmarc_found = $dmarc ?? $domain->dmarc_found;
        $domain->in_conflict = false;
        $domain->checked_at = now();
        $domain->verified_at = $domain->ownership_verified && $domain->dkim_verified
            ? ($domain->verified_at ?? now())
            : null;

        try {
            // The inner transaction keeps an outer one usable after the violation.
            DB::transaction(fn () => $domain->save());
        } catch (UniqueConstraintViolationException) {
            $domain->verified_at = null;
            $domain->in_conflict = true;
            $domain->save();
        }
    }

    public function delete(SendingDomain $domain): void
    {
        $domain->delete();
        $this->forgetInProvider($domain->name);
    }

    /** Another provider means other DNS records, so every domain starts again. */
    public function resetAfterProviderChange(): void
    {
        SendingDomain::query()->update([
            'provider_records' => '[]',
            'dkim_verified' => false,
            'verified_at' => null,
            'checked_at' => null,
        ]);
    }

    /**
     * Only the platform account is cleaned up. An account connected by a
     * company may be used by its other systems.
     */
    public function forgetInProvider(string $name): void
    {
        if ($this->providers->teamsBringTheirOwn() || DB::table('sending_domains')->where('name', $name)->exists()) {
            return;
        }

        $provider = $this->providers->current();

        if ($provider instanceof ManagesDomains) {
            rescue(fn () => $provider->removeDomain($name));
        }
    }

    private function providerState(SendingDomain $domain, ?EmailProvider $provider, bool $owned): DomainState
    {
        if ($provider === null) {
            return new DomainState([], false);
        }

        if ($provider instanceof ManagesDomains) {
            return $provider->syncDomain($domain->name, trusted: $owned || $this->providers->teamsBringTheirOwn());
        }

        // Generic SMTP: we can only see whether the DKIM key is published.
        return new DomainState([], $domain->dkim_selector === null ? false : $this->hasTxt(
            "{$domain->dkim_selector}._domainkey.{$domain->name}",
            fn (string $txt) => preg_match('/(^|;)\s*p=[A-Za-z0-9+\/]/', $txt) === 1,
        ));
    }

    /** @param callable(string): bool $matches */
    private function hasTxt(string $name, callable $matches): ?bool
    {
        $records = $this->dns->txt($name);

        return $records === null ? null : array_any($records, $matches);
    }
}
