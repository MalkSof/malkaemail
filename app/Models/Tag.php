<?php

namespace App\Models;

use App\Tenancy\BelongsToTeam;
use App\Tenancy\TeamContext;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/**
 * Data classification: Internal.
 *
 * @property int $id
 * @property int $team_id
 * @property string $name
 * @property int|null $contacts_count
 */
#[Fillable(['name'])]
class Tag extends Model
{
    use BelongsToTeam;

    /** @return BelongsToMany<Contact, $this> */
    public function contacts(): BelongsToMany
    {
        return $this->belongsToMany(Contact::class)
            ->withPivotValue('team_id', app(TeamContext::class)->id());
    }
}
