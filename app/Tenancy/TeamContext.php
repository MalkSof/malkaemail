<?php

namespace App\Tenancy;

use App\Models\Team;
use Closure;

/**
 * Holds the team the current request or job works for.
 *
 * Requests get it from EnsureTeamMembership. Jobs and commands must call
 * run() with an explicit team.
 */
class TeamContext
{
    private ?int $teamId = null;

    public function set(Team|int $team): void
    {
        $this->teamId = $team instanceof Team ? $team->id : $team;
    }

    public function id(): int
    {
        return $this->teamId ?? throw new MissingTeamContext;
    }

    /**
     * @template T
     *
     * @param  Closure(): T  $callback
     * @return T
     */
    public function run(Team|int $team, Closure $callback): mixed
    {
        $previous = $this->teamId;
        $this->set($team);

        try {
            return $callback();
        } finally {
            $this->teamId = $previous;
        }
    }
}
