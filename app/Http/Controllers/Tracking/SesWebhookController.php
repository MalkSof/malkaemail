<?php

namespace App\Http\Controllers\Tracking;

use App\Http\Controllers\Controller;
use App\Mail\Events\SesEventHandler;
use App\Mail\Events\SnsReceiver;
use App\Models\ProviderConnection;
use App\Tenancy\TeamScope;
use Aws\Sns\Exception\InvalidSnsMessageException;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/** Amazon repeats the message until it gets a 200, so it is answered after saving. */
class SesWebhookController extends Controller
{
    public function __invoke(Request $request, string $connection, SnsReceiver $sns, SesEventHandler $events): Response
    {
        $own = $connection === 'platform' ? null : ProviderConnection::withoutGlobalScope(TeamScope::class)->where('webhook_token', $connection)->first();
        $topic = $connection === 'platform' ? config('malka.ses_topic_arn') : $own?->topic_arn;
        abort_if(blank($topic), 404);

        try {
            $message = $sns->read($request->getContent(), $topic);

            if ($message['Type'] === 'SubscriptionConfirmation') {
                $sns->confirm($message);
            } elseif ($message['Type'] === 'Notification') {
                $events->handle((string) $message['Message'], $own?->team_id);
            }
        } catch (InvalidSnsMessageException) {
            abort(403);
        }

        if ($own !== null && $own->events_confirmed_at === null) {
            ProviderConnection::withoutGlobalScope(TeamScope::class)->whereKey($own->id)->update(['events_confirmed_at' => now()]);
        }

        return response()->noContent(200);
    }
}
