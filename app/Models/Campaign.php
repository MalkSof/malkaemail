<?php

namespace App\Models;

use App\Enums\CampaignProblem;
use App\Enums\CampaignStatus;
use App\Tenancy\BelongsToTeam;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Status changes go through App\Campaigns\CampaignControl.
 *
 * Data classification: Internal.
 *
 * @property int $id
 * @property int $team_id
 * @property string $name
 * @property CampaignStatus $status
 * @property CampaignProblem|null $problem
 * @property string $subject
 * @property string|null $preheader
 * @property string $from_name
 * @property string $from_email
 * @property string|null $reply_to
 * @property string $locale
 * @property string $mjml
 * @property string|null $html
 * @property string|null $text
 * @property string|null $audience_type
 * @property int|null $audience_id
 * @property int $recipients_count
 * @property CarbonImmutable|null $scheduled_at
 * @property CarbonImmutable|null $started_at
 * @property CarbonImmutable|null $finished_at
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 */
#[Fillable(['user_id', 'name', 'subject', 'preheader', 'from_name', 'from_email', 'reply_to', 'locale', 'mjml', 'audience_type', 'audience_id'])]
class Campaign extends Model
{
    use BelongsToTeam;

    /** @var array<string, mixed> */
    protected $attributes = ['status' => 'draft', 'recipients_count' => 0];

    /** @return HasMany<CampaignRecipient, $this> */
    public function recipients(): HasMany
    {
        return $this->hasMany(CampaignRecipient::class);
    }

    /** @return HasMany<CampaignLink, $this> */
    public function links(): HasMany
    {
        return $this->hasMany(CampaignLink::class);
    }

    public function fromDomain(): string
    {
        return substr((string) strrchr($this->from_email, '@'), 1);
    }

    /** @return array<string, mixed> What the lists show */
    public function summary(): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'subject' => $this->subject,
            'status' => $this->status->value,
            'statusLabel' => $this->status->label(),
            'hasProblem' => $this->problem !== null,
            'recipients' => $this->recipients_count,
            'scheduledAt' => $this->scheduled_at?->toISOString(),
            'startedAt' => $this->started_at?->toISOString(),
            'updatedAt' => $this->updated_at->toISOString(),
        ];
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'status' => CampaignStatus::class,
            'problem' => CampaignProblem::class,
            'scheduled_at' => 'datetime',
            'started_at' => 'datetime',
            'finished_at' => 'datetime',
        ];
    }
}
