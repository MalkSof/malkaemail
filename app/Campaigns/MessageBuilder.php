<?php

namespace App\Campaigns;

use App\Email\Personalizer;
use App\Mail\OutgoingEmail;
use App\Models\Campaign;
use App\Models\CampaignLink;
use App\Models\CampaignRecipient;
use App\Models\Contact;
use App\Tracking\TrackingLinks;

/** The final email for one person. */
class MessageBuilder
{
    public function __construct(private TrackingLinks $tracking) {}

    public function build(Campaign $campaign, CampaignRecipient $recipient, Contact $contact): OutgoingEmail
    {
        $unsubscribe = $this->tracking->unsubscribe($recipient->id);
        $clicks = CampaignLink::where('campaign_id', $campaign->id)->pluck('id')
            ->mapWithKeys(fn (int $id) => ["click_{$id}" => $this->tracking->click($recipient->id, $id)]);
        // Ours go last: a custom field cannot replace them.
        $values = [...Personalizer::valuesFor($contact), ...$clicks, Personalizer::UNSUBSCRIBE => $unsubscribe];
        $pixel = '<img src="'.e($this->tracking->open($recipient->id)).'" width="1" height="1" alt="" style="display:block">';

        return new OutgoingEmail(
            fromEmail: $campaign->from_email,
            fromName: $campaign->from_name,
            to: $contact->email,
            subject: Personalizer::subject($campaign->subject, $values) ?: '-',
            html: str_replace('</body>', "{$pixel}</body>", Personalizer::html((string) $campaign->html, $values)),
            text: Personalizer::text((string) $campaign->text, $values),
            headers: [
                'List-Unsubscribe' => "<{$unsubscribe}>",
                'List-Unsubscribe-Post' => 'List-Unsubscribe=One-Click',
            ],
            replyTo: $campaign->reply_to,
            reference: (string) $recipient->id,
        );
    }
}
