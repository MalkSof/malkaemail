<?php

namespace App\Tenancy;

use App\Models\Team;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Required on every model whose table has a team_id column.
 * TeamIsolationTest fails when a model is missing it.
 */
trait BelongsToTeam
{
    public static function bootBelongsToTeam(): void
    {
        static::addGlobalScope(new TeamScope);

        static::creating(function (Model $model): void {
            $model->setAttribute('team_id', $model->getAttribute('team_id') ?? app(TeamContext::class)->id());
        });

        $guard = function (Model $model): void {
            $teamId = $model->getAttribute('team_id');

            if ($teamId !== null && $teamId !== app(TeamContext::class)->id()) {
                throw new CrossTeamWrite;
            }
        };

        static::saving($guard);
        static::deleting($guard);
    }

    /**
     * @return BelongsTo<Team, $this>
     */
    public function team(): BelongsTo
    {
        return $this->belongsTo(Team::class);
    }
}
