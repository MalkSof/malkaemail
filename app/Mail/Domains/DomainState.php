<?php

namespace App\Mail\Domains;

final readonly class DomainState
{
    /**
     * @param  list<array{type: string, name: string, value: string, purpose: string}>  $records
     * @param  bool|null  $verified  null when it could not be determined
     */
    public function __construct(public array $records, public ?bool $verified) {}
}
