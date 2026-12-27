<?php

namespace App\Models;

use App\Enums\SuppressionReason;
use App\Tenancy\BelongsToTeam;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * An address the company must not write to. Written through App\Contacts\Suppressions.
 *
 * Data classification: Confidential (personal data).
 *
 * @property int $id
 * @property int $team_id
 * @property string $email_hash
 * @property string|null $email
 * @property SuppressionReason $reason
 * @property int|null $user_id
 * @property CarbonImmutable $created_at
 */
class Suppression extends Model
{
    use BelongsToTeam;

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['reason' => SuppressionReason::class];
    }
}
