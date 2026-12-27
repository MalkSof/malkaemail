<?php

namespace App\Models;

use App\Enums\RecipientStatus;
use App\Tenancy\BelongsToTeam;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One email for one person. Its dates are the source of every statistic.
 *
 * Data classification: Confidential (personal data).
 *
 * @property int $id
 * @property int $team_id
 * @property int $campaign_id
 * @property int $contact_id
 * @property string $email_hash
 * @property RecipientStatus $status
 * @property int $attempts
 * @property string|null $provider_message_id
 * @property string|null $error
 * @property string|null $bounce_type
 * @property CarbonImmutable|null $sent_at
 * @property CarbonImmutable|null $delivered_at
 * @property CarbonImmutable|null $bounced_at
 * @property CarbonImmutable|null $complained_at
 * @property CarbonImmutable|null $opened_at
 * @property CarbonImmutable|null $clicked_at
 * @property CarbonImmutable|null $unsubscribed_at
 * @property-read Contact|null $contact
 * @property-read Campaign $campaign
 */
class CampaignRecipient extends Model
{
    use BelongsToTeam;

    public $timestamps = false;

    protected $guarded = ['*'];

    /** @return BelongsTo<Contact, $this> */
    public function contact(): BelongsTo
    {
        return $this->belongsTo(Contact::class);
    }

    /** @return BelongsTo<Campaign, $this> */
    public function campaign(): BelongsTo
    {
        return $this->belongsTo(Campaign::class);
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'status' => RecipientStatus::class,
            ...array_fill_keys(['sent_at', 'delivered_at', 'bounced_at', 'complained_at', 'opened_at', 'clicked_at', 'unsubscribed_at'], 'datetime'),
        ];
    }
}
