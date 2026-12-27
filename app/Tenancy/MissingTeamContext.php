<?php

namespace App\Tenancy;

use RuntimeException;

class MissingTeamContext extends RuntimeException
{
    public function __construct()
    {
        parent::__construct('A team-owned model was used without an active team.');
    }
}
