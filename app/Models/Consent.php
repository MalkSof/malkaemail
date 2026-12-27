<?php

namespace App\Models;

use App\Tenancy\BelongsToTeam;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/**
 * Append-only history of what each contact accepted or withdrew.
 * Only disappears together with the contact.
 *
 * Data classification: Confidential (personal data).
 *
 * @property int $id
 * @property int $team_id
 * @property int $contact_id
 * @property int|null $import_id
 * @property int|null $user_id
 * @property string $type "granted" or "withdrawn"
 * @property string $source "manual" or "import"
 * @property string|null $evidence Null in imports: it is in the import.
 * @property CarbonImmutable $created_at
 * @property-read Import|null $import
 */
#[Fillable(['contact_id', 'import_id', 'user_id', 'type', 'source', 'evidence'])]
class Consent extends Model
{
    use BelongsToTeam;

    public const UPDATED_AT = null;

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Consents cannot be changed.'));
        static::deleting(fn () => throw new LogicException('Consents cannot be deleted.'));
    }

    /** @return BelongsTo<Import, $this> */
    public function import(): BelongsTo
    {
        return $this->belongsTo(Import::class);
    }
}
