<?php

namespace App\Models;

use App\Tenancy\BelongsToTeam;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * Saved filters. Who belongs is calculated every time, never stored.
 *
 * Data classification: Internal.
 *
 * @property int $id
 * @property int $team_id
 * @property string $name
 * @property array{match: string, conditions: list<array{field: string, operator: string, value: string|null}>} $rules
 */
#[Fillable(['name', 'rules'])]
class Segment extends Model
{
    use BelongsToTeam;

    /** Whether any saved segment filters by this field, or by this list or tag. */
    public static function anyUses(string $field, ?int $id = null): bool
    {
        return static::query()->get()->contains(
            fn (Segment $segment) => collect($segment->rules['conditions'])->contains(
                fn (array $condition) => $condition['field'] === $field && ($id === null || (int) $condition['value'] === $id),
            ),
        );
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['rules' => 'array'];
    }
}
