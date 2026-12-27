<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Sent by anybody from the public form. Only administrators read it.
 *
 * Classification: confidential (email and words of a person).
 *
 * @property int $id
 * @property int|null $team_id
 * @property int|null $campaign_id
 * @property string|null $email
 * @property string $message
 * @property Carbon|null $resolved_at
 * @property int|null $resolved_by
 * @property Carbon $created_at
 * @property-read Team|null $team
 */
#[Fillable(['team_id', 'campaign_id', 'email', 'message'])]
class AbuseReport extends Model
{
    /** @return BelongsTo<Team, $this> */
    public function team(): BelongsTo
    {
        return $this->belongsTo(Team::class)->withTrashed();
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['resolved_at' => 'datetime'];
    }
}
