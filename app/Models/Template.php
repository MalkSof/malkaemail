<?php

namespace App\Models;

use App\Tenancy\BelongsToTeam;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * A reusable design. The MJML is already sanitized by App\Email\EmailCompiler.
 *
 * Data classification: Internal.
 *
 * @property int $id
 * @property int $team_id
 * @property string $name
 * @property string $mjml
 * @property CarbonImmutable $updated_at
 */
#[Fillable(['name', 'mjml'])]
class Template extends Model
{
    use BelongsToTeam;
}
