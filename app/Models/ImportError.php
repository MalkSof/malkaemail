<?php

namespace App\Models;

use App\Enums\ImportErrorReason;
use App\Tenancy\BelongsToTeam;
use Illuminate\Database\Eloquent\Model;

/**
 * Data classification: Confidential (personal data). Deleted after 30 days.
 *
 * @property int $id
 * @property int $team_id
 * @property int $import_id
 * @property int $row_number
 * @property string|null $email
 * @property ImportErrorReason $reason
 * @property string|null $detail
 */
class ImportError extends Model
{
    use BelongsToTeam;

    public $timestamps = false;

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['reason' => ImportErrorReason::class];
    }
}
