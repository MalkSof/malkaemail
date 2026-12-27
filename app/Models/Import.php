<?php

namespace App\Models;

use App\Enums\ImportStatus;
use App\Tenancy\BelongsToTeam;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Data classification: Confidential (the sample contains personal data).
 *
 * @property int $id
 * @property int $team_id
 * @property int|null $user_id
 * @property ImportStatus $status
 * @property string $original_name
 * @property string|null $path
 * @property string $delimiter
 * @property bool $has_header
 * @property list<string> $columns
 * @property list<list<string>> $sample
 * @property array<int, string> $mapping Column number => email, first_name, last_name or field:{key}
 * @property int|null $contact_list_id
 * @property int|null $tag_id
 * @property string $date_order
 * @property bool $update_existing
 * @property string|null $consent_evidence
 * @property int $byte_offset
 * @property int $total_rows
 * @property int $processed_rows
 * @property int $created_count
 * @property int $existing_count
 * @property int $suppressed_count
 * @property int $failed_count
 * @property CarbonImmutable|null $finished_at
 * @property CarbonImmutable $created_at
 */
#[Fillable([
    'user_id', 'status', 'original_name', 'path', 'delimiter', 'has_header', 'columns', 'sample', 'mapping',
    'contact_list_id', 'tag_id', 'date_order', 'update_existing', 'consent_evidence', 'byte_offset', 'total_rows',
])]
class Import extends Model
{
    use BelongsToTeam;

    /** @return HasMany<ImportError, $this> */
    public function errors(): HasMany
    {
        return $this->hasMany(ImportError::class);
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'status' => ImportStatus::class,
            'has_header' => 'boolean',
            'columns' => 'array',
            'sample' => 'array',
            'mapping' => 'array',
            'update_existing' => 'boolean',
            'finished_at' => 'datetime',
        ];
    }
}
