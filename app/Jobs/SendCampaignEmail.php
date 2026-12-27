<?php

namespace App\Jobs;

use App\Campaigns\CampaignControl;
use App\Campaigns\DailyLimit;
use App\Campaigns\MessageBuilder;
use App\Campaigns\SendingChannel;
use App\Enums\CampaignProblem;
use App\Enums\CampaignStatus;
use App\Enums\RecipientStatus;
use App\Enums\SendingStatus;
use App\Enums\SendOutcome;
use App\Mail\OutgoingEmail;
use App\Mail\Providers\EmailProvider;
use App\Mail\Providers\ProviderFactory;
use App\Models\Campaign;
use App\Models\CampaignRecipient;
use App\Models\Contact;
use App\Models\Team;
use App\Tenancy\TeamContext;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Sends one email. Safe to run twice: only the worker that moves the recipient
 * from "queued" to "sending" calls the provider, and it does it once.
 *
 * If it dies after that, the recipient stays in "sending" and the dispatcher
 * marks it as uncertain. Nothing here retries a doubtful email.
 */
class SendCampaignEmail implements ShouldQueue
{
    use Queueable;

    private const MAX_REJECTIONS_IN_A_ROW = 20;

    /** For a recipient whose server keeps answering "later". */
    private const MAX_ATTEMPTS = 8;

    public int $tries = 1;

    public int $timeout = 60;

    public function __construct(public int $teamId, public int $recipientId)
    {
        $this->onQueue('sending');
    }

    public function handle(TeamContext $context, ProviderFactory $providers, SendingChannel $channel, MessageBuilder $messages, CampaignControl $control): void
    {
        $context->run($this->teamId, function () use ($providers, $channel, $messages, $control): void {
            $recipient = CampaignRecipient::with(['campaign', 'contact'])->find($this->recipientId);

            if ($recipient?->status !== RecipientStatus::Queued) {
                return;
            }

            $campaign = $recipient->campaign;

            if ($recipient->contact === null) {
                $this->leave(RecipientStatus::Skipped);

                return;
            }

            $provider = $providers->current();
            $key = $channel->key($this->teamId);

            if ($provider === null) {
                $this->leave(RecipientStatus::Pending);
                $control->pause($campaign, CampaignProblem::NoProvider);

                return;
            }

            $email = $messages->build($campaign, $recipient, $recipient->contact);

            if ($channel->isOnHold($this->teamId) || ! $channel->waitForTurn($key, $provider->maxPerSecond())) {
                $this->leave(RecipientStatus::Pending);

                return;
            }

            if (! $control->hasDomain($campaign)) {
                $this->leave(RecipientStatus::Pending);
                $control->pause($campaign, CampaignProblem::NoDomain);

                return;
            }

            $sent = $channel->withRoom($this->teamId, function () use ($campaign, $recipient, $provider, $email, $channel, $control): void {
                if ($this->reserve($campaign, $recipient->contact)) {
                    $this->send($campaign, $provider, $email, $channel, $control);
                }
            });

            if (! $sent) {
                $this->leave(RecipientStatus::Pending);
            }
        });
    }

    private function send(Campaign $campaign, EmailProvider $provider, OutgoingEmail $email, SendingChannel $channel, CampaignControl $control): void
    {
        $result = $provider->send($email);

        if ($result->outcome === SendOutcome::NotSent) {
            $this->notSent($channel, $campaign, $control, (string) $result->error);

            return;
        }

        $this->finish(match ($result->outcome) {
            SendOutcome::Accepted => ['status' => RecipientStatus::Sent, 'sent_at' => now(), 'provider_message_id' => $result->messageId],
            SendOutcome::Rejected => ['status' => RecipientStatus::Failed, 'error' => mb_substr((string) $result->error, 0, 100)],
            SendOutcome::Uncertain => ['status' => RecipientStatus::Uncertain, 'error' => mb_substr((string) $result->error, 0, 100)],
        });

        match ($result->outcome) {
            SendOutcome::Accepted => $this->accepted($channel, $campaign),
            SendOutcome::Rejected => $this->rejected($campaign, $control),
            SendOutcome::Uncertain => null,
        };
    }

    /** The last check, in the database and immediately before calling the provider. */
    private function reserve(Campaign $campaign, Contact $contact): bool
    {
        return DB::transaction(function () use ($campaign, $contact): bool {
            $team = Team::find($this->teamId);
            $allowed = $team?->sending_status === SendingStatus::Active
                // Blocks a cancellation until this email is reserved, and the other way round.
                && Campaign::whereKey($campaign->id)->sharedLock()->value('status') === CampaignStatus::Sending;

            if (! $allowed) {
                // A cancelled campaign already changed its recipients.
                $this->leave(RecipientStatus::Pending);

                return false;
            }

            if (DB::table('suppressions')->where('team_id', $this->teamId)->where('email_hash', $contact->email_hash)->exists()) {
                $this->leave(RecipientStatus::Skipped);

                return false;
            }

            $reserved = CampaignRecipient::whereKey($this->recipientId)
                ->where('status', RecipientStatus::Queued)
                ->update(['status' => RecipientStatus::Sending, 'sending_at' => now(), 'attempts' => DB::raw('attempts + 1')]) === 1;

            if ($reserved && ! DailyLimit::take($this->teamId, DailyLimit::of($team))) {
                $this->finish(['status' => RecipientStatus::Pending]);

                return false;
            }

            return $reserved;
        });
    }

    /** The provider was not called. */
    private function leave(RecipientStatus $status): void
    {
        CampaignRecipient::whereKey($this->recipientId)->where('status', RecipientStatus::Queued)->update(['status' => $status]);
    }

    /** @param array<string, mixed> $changes */
    private function finish(array $changes): void
    {
        CampaignRecipient::whereKey($this->recipientId)->where('status', RecipientStatus::Sending)->update($changes);
    }

    private function accepted(SendingChannel $channel, Campaign $campaign): void
    {
        $channel->works($this->teamId);
        Cache::forget($this->rejectionsKey($campaign));
    }

    private function rejected(Campaign $campaign, CampaignControl $control): void
    {
        $key = $this->rejectionsKey($campaign);
        Cache::add($key, 0, 3600);

        // One bad address is normal. Many in a row are a problem of the sender.
        if (Cache::increment($key) >= self::MAX_REJECTIONS_IN_A_ROW) {
            $control->pause($campaign, CampaignProblem::Rejections);
            Cache::forget($key);
        }
    }

    private function notSent(SendingChannel $channel, Campaign $campaign, CampaignControl $control, string $error): void
    {
        DB::transaction(function () use ($campaign, $error): void {
            // A cancellation skips what is being sent, so it is applied here.
            $cancelled = Campaign::whereKey($campaign->id)->sharedLock()->value('status') === CampaignStatus::Cancelled;
            // An explicit "later" can be about this address only, and would never end.
            $giveUp = str_starts_with($error, 'smtp_4')
                && CampaignRecipient::whereKey($this->recipientId)->value('attempts') >= self::MAX_ATTEMPTS;

            $this->finish(match (true) {
                $cancelled => ['status' => RecipientStatus::Cancelled],
                $giveUp => ['status' => RecipientStatus::Failed, 'error' => $error],
                default => ['status' => RecipientStatus::Pending],
            });
        });

        DailyLimit::giveBack($this->teamId);

        if ($channel->hold($this->teamId)) {
            $control->pause($campaign, CampaignProblem::ProviderFailing);
            $channel->works($this->teamId);
        }
    }

    private function rejectionsKey(Campaign $campaign): string
    {
        return "send-rejections:{$campaign->id}";
    }
}
