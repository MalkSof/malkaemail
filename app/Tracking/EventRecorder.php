<?php

namespace App\Tracking;

use App\Contacts\Suppressions;
use App\Enums\RecipientStatus;
use App\Enums\SuppressionReason;
use App\Models\CampaignRecipient;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Saves the event, the dates of the recipient and the suppression together.
 * Safe to repeat and to receive in any order.
 */
class EventRecorder
{
    private const DATES = [
        'delivered' => 'delivered_at',
        'bounced' => 'bounced_at',
        'complained' => 'complained_at',
        'opened' => 'opened_at',
        'clicked' => 'clicked_at',
        'unsubscribed' => 'unsubscribed_at',
    ];

    public function __construct(private Suppressions $suppressions) {}

    /**
     * @param  key-of<self::DATES>|'rejected'  $type
     * @param  string  $dedupe  Identical when the same event arrives again
     * @param  array<string, string>  $data
     */
    public function record(CampaignRecipient $recipient, string $type, CarbonImmutable $occurredAt, string $dedupe, array $data = [], ?int $linkId = null): void
    {
        DB::transaction(function () use ($recipient, $type, $occurredAt, $dedupe, $data, $linkId): void {
            DB::table('email_events')->insertOrIgnore([
                'team_id' => $recipient->team_id,
                'campaign_id' => $recipient->campaign_id,
                'recipient_id' => $recipient->id,
                'link_id' => $linkId,
                'type' => $type,
                'data' => json_encode((object) $data, JSON_THROW_ON_ERROR),
                'dedupe_key' => hash('sha256', $dedupe),
                'occurred_at' => $occurredAt->utc()->startOfSecond(),
            ]);

            foreach ([self::DATES[$type] ?? null, $type === 'clicked' ? 'opened_at' : null] as $column) {
                if ($column !== null) {
                    CampaignRecipient::whereKey($recipient->id)->whereNull($column)->update([$column => $occurredAt]);
                }
            }

            if ($type === 'bounced') {
                // A temporary one that arrives later does not hide the permanent one.
                CampaignRecipient::whereKey($recipient->id)
                    ->whereRaw("bounce_type IS DISTINCT FROM 'permanent'")
                    ->update(['bounce_type' => $data['bounce'] ?? null]);
            }

            $reason = match (true) {
                $type === 'unsubscribed' => SuppressionReason::Unsubscribed,
                $type === 'complained' => SuppressionReason::Complaint,
                $type === 'bounced' && ($data['bounce'] ?? null) === 'permanent' => SuppressionReason::Bounce,
                default => null,
            };

            if ($reason !== null) {
                $this->suppressions->addHash($recipient->email_hash, $reason);
            }
        });
    }

    /**
     * Opens and clicks: only the first one of each person, and of each link, is stored.
     *
     * @param  'opened'|'clicked'  $type
     */
    public function recordFirst(CampaignRecipient $recipient, string $type, ?int $linkId = null): void
    {
        $exists = DB::table('email_events')
            ->where('recipient_id', $recipient->id)
            ->where('type', $type)
            ->where('link_id', $linkId)
            ->exists();

        if (! $exists) {
            $this->record($recipient, $type, CarbonImmutable::now(), "{$type}:{$recipient->id}:{$linkId}", linkId: $linkId);
        }
    }

    /**
     * An event proves what happened with an email whose answer was lost, even if
     * a person already asked to send it again and it is waiting.
     */
    public function confirmSending(CampaignRecipient $recipient, ?string $messageId, bool $rejected): void
    {
        CampaignRecipient::whereKey($recipient->id)
            ->whereIn('status', [
                RecipientStatus::Uncertain, RecipientStatus::Sending, RecipientStatus::Pending, RecipientStatus::Queued,
                ...($rejected ? [RecipientStatus::Sent] : []),
            ])
            ->update($rejected
                ? ['status' => RecipientStatus::Failed, 'error' => 'rejected']
                : ['status' => RecipientStatus::Sent, 'sent_at' => DB::raw('sending_at'), 'provider_message_id' => $messageId, 'error' => null]);
    }
}
