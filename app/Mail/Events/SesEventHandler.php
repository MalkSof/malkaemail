<?php

namespace App\Mail\Events;

use App\Mail\Providers\SesProvider;
use App\Models\CampaignRecipient;
use App\Tenancy\TeamContext;
use App\Tracking\EventRecorder;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Reads an event published by Amazon SES.
 *
 * https://docs.aws.amazon.com/ses/latest/dg/event-publishing-retrieving-sns-contents.html
 */
class SesEventHandler
{
    public function __construct(private TeamContext $context, private EventRecorder $events) {}

    /**
     * @param  int|null  $teamId  Owner of the AWS account. An account can only report on
     *                            its own emails. Null: the platform account, that sends for all.
     */
    public function handle(string $json, ?int $teamId): void
    {
        $event = json_decode($json, true, 32);
        $reference = is_array($event) ? ($event['mail']['tags'][SesProvider::REFERENCE_TAG][0] ?? null) : null;

        // Emails that were not sent by us, tests of the console, etc.
        if (! is_string($reference) || preg_match('/\A\d{1,18}\z/', $reference) !== 1) {
            return;
        }

        $owner = DB::table('campaign_recipients')->where('id', $reference)->value('team_id');

        if ($owner === null || ($teamId !== null && $owner !== $teamId)) {
            return;
        }

        $this->context->run($owner, fn () => $this->record($event, CampaignRecipient::findOrFail($reference)));
    }

    /** @param array<string, mixed> $event */
    private function record(array $event, CampaignRecipient $recipient): void
    {
        $type = $event['eventType'] ?? null;
        $messageId = is_string($event['mail']['messageId'] ?? null) ? $event['mail']['messageId'] : null;

        $this->events->confirmSending($recipient, $messageId, rejected: $type === 'Reject');

        $details = $event[strtolower((string) $type)] ?? [];
        $date = $this->date($details['timestamp'] ?? $event['mail']['timestamp'] ?? null);
        $dedupe = implode(':', [$messageId, $type, $recipient->id, $details['feedbackId'] ?? '', $details['timestamp'] ?? '']);

        match ($type) {
            'Delivery' => $this->events->record($recipient, 'delivered', $date, $dedupe),
            'Bounce' => $this->events->record($recipient, 'bounced', $date, $dedupe, [
                'bounce' => ($details['bounceType'] ?? null) === 'Permanent' ? 'permanent' : 'temporary',
                'detail' => mb_substr((string) ($details['bounceSubType'] ?? ''), 0, 50),
            ]),
            // "Not spam" is the opposite of a complaint.
            'Complaint' => ($details['complaintFeedbackType'] ?? null) === 'not-spam'
                ? null
                : $this->events->record($recipient, 'complained', $date, $dedupe),
            'Reject' => $this->events->record($recipient, 'rejected', $date, $dedupe),
            default => null,
        };
    }

    private function date(mixed $value): CarbonImmutable
    {
        try {
            return is_string($value) ? CarbonImmutable::parse($value)->utc() : CarbonImmutable::now();
        } catch (Throwable) {
            return CarbonImmutable::now();
        }
    }
}
