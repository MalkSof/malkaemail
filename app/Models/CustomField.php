<?php

namespace App\Models;

use App\Enums\CustomFieldType;
use App\Tenancy\BelongsToTeam;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/**
 * Data classification: Internal.
 *
 * @property int $id
 * @property int $team_id
 * @property string $key
 * @property string $name
 * @property CustomFieldType $type
 */
#[Fillable(['key', 'name', 'type'])]
class CustomField extends Model
{
    use BelongsToTeam;

    /** Lowercase letters, digits and underscores: templates will use it as a variable. */
    public static function keyFor(string $name): string
    {
        return Str::limit(Str::slug($name, '_'), 50, '');
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['type' => CustomFieldType::class];
    }
}
