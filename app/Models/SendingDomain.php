<?php

namespace App\Models;

use App\Tenancy\BelongsToTeam;
use Carbon\CarbonImmutable;
use Database\Factories\SendingDomainFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * A domain the company sends from. A verified domain belongs to one company only.
 *
 * Data classification: Internal.
 *
 * @property int $id
 * @property int $team_id
 * @property string $name
 * @property string $ownership_token
 * @property string|null $dkim_selector
 * @property list<array{type: string, name: string, value: string, purpose: string}> $provider_records
 * @property bool $ownership_verified
 * @property bool $dkim_verified
 * @property bool $dmarc_found
 * @property bool $in_conflict
 * @property CarbonImmutable|null $verified_at
 * @property CarbonImmutable|null $checked_at
 */
#[Fillable(['name', 'ownership_token', 'dkim_selector'])]
class SendingDomain extends Model
{
    /** @use HasFactory<SendingDomainFactory> */
    use BelongsToTeam, HasFactory;

    /** @var array<string, mixed> */
    protected $attributes = [
        'provider_records' => '[]',
        'ownership_verified' => false,
        'dkim_verified' => false,
        'dmarc_found' => false,
        'in_conflict' => false,
    ];

    public function ownershipRecordName(): string
    {
        return "_malkamail.{$this->name}";
    }

    public function ownershipRecordValue(): string
    {
        return "malkamail-verification={$this->ownership_token}";
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'provider_records' => 'array',
            'ownership_verified' => 'boolean',
            'dkim_verified' => 'boolean',
            'dmarc_found' => 'boolean',
            'in_conflict' => 'boolean',
            'verified_at' => 'datetime',
            'checked_at' => 'datetime',
        ];
    }
}
