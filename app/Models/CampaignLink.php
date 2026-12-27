<?php

namespace App\Models;

use App\Tenancy\BelongsToTeam;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * Destination of a link. Clicks carry only its id, so nobody can choose another.
 *
 * Data classification: Internal.
 *
 * @property int $id
 * @property int $team_id
 * @property int $campaign_id
 * @property string $url
 */
#[Fillable(['campaign_id', 'url'])]
class CampaignLink extends Model
{
    use BelongsToTeam;

    public $timestamps = false;
}
