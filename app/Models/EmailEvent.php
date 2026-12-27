<?php

namespace App\Models;

use App\Tenancy\BelongsToTeam;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * What happened to an email. Read only: App\Tracking\EventRecorder writes it.
 *
 * Data classification: Confidential (personal data).
 *
 * @property int $team_id
 * @property int $campaign_id
 * @property int $recipient_id
 * @property int|null $link_id
 * @property string $type
 * @property CarbonImmutable $occurred_at
 */
class EmailEvent extends Model
{
    use BelongsToTeam;

    public $timestamps = false;

    protected $guarded = ['*'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['occurred_at' => 'datetime', 'data' => 'array'];
    }
}
