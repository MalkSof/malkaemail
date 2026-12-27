<?php

namespace App\Tenancy;

use RuntimeException;

class CrossTeamWrite extends RuntimeException
{
    public function __construct()
    {
        parent::__construct('Tried to write a model that belongs to another team.');
    }
}
