<?php

namespace App\Mail\Providers;

use App\Mail\Domains\DomainState;

/** Providers with the DomainManagement capability. */
interface ManagesDomains
{
    /**
     * Registers the domain if needed and returns its current state. Idempotent.
     *
     * @param  bool  $trusted  False until the company proves that the domain is
     *                         theirs in an account that it shares with others.
     *                         Then nothing that already existed is changed.
     *
     * @throws ProviderException
     */
    public function syncDomain(string $domain, bool $trusted): DomainState;

    /**
     * Only removes what this application registered.
     *
     * @throws ProviderException
     */
    public function removeDomain(string $domain): void;
}
