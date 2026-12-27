<?php

namespace App\Http\Controllers\Tracking;

use App\Http\Controllers\Controller;
use App\Models\CampaignLink;
use App\Models\CampaignRecipient;
use App\Models\Team;
use App\Tenancy\TeamContext;
use App\Tracking\EventRecorder;
use App\Tracking\TrackingLinks;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;

/**
 * Pages opened from an email, without a session. The signature of the link
 * says which email it was, and with it, which company.
 */
class TrackingController extends Controller
{
    private const PIXEL = 'R0lGODlhAQABAIAAAAAAAP///yH5BAEAAAAALAAAAAABAAEAAAIBRAA7';

    public function __construct(private TrackingLinks $links, private EventRecorder $events, private TeamContext $context) {}

    public function open(Request $request, string $token): Response
    {
        $this->with('o', $token, function (CampaignRecipient $recipient) use ($request): void {
            if ($request->isMethod('GET')) {
                $this->events->recordFirst($recipient, 'opened');
            }
        });

        return response((string) base64_decode(self::PIXEL), 200, ['Content-Type' => 'image/gif', 'Cache-Control' => 'no-store, private']);
    }

    /** The destination comes from the database, never from the address. */
    public function click(Request $request, string $token): RedirectResponse
    {
        return $this->with('c', $token, function (CampaignRecipient $recipient, int $linkId) use ($request): RedirectResponse {
            $link = CampaignLink::where('campaign_id', $recipient->campaign_id)->findOrFail($linkId);

            if ($request->isMethod('GET')) {
                $this->events->recordFirst($recipient, 'clicked', $link->id);
            }

            return redirect()->away($link->url, 302, ['Cache-Control' => 'no-store, private', 'Referrer-Policy' => 'no-referrer']);
        }) ?? abort(404);
    }

    /** Only shows a button: security scanners open every link of an email. */
    public function confirmUnsubscribe(string $token): Response
    {
        return $this->with('u', $token, fn (CampaignRecipient $recipient) => $this->page($recipient, $token, done: false)) ?? abort(404);
    }

    /** From the button of the page or from the email program (RFC 8058). */
    public function unsubscribe(string $token): Response
    {
        return $this->with('u', $token, function (CampaignRecipient $recipient) use ($token): Response {
            $this->events->record($recipient, 'unsubscribed', $recipient->unsubscribed_at ?? CarbonImmutable::now(), "unsubscribed:{$recipient->id}");

            return $this->page($recipient, $token, done: true);
        }) ?? abort(404);
    }

    private function page(CampaignRecipient $recipient, string $token, bool $done): Response
    {
        app()->setLocale($recipient->campaign->locale);

        return response()->view('tracking.unsubscribe', [
            'company' => Team::withTrashed()->findOrFail($recipient->team_id)->name,
            'token' => $token,
            'done' => $done,
        ])->withHeaders([
            'Content-Security-Policy' => "default-src 'none'; style-src 'unsafe-inline'; form-action 'self'; frame-ancestors 'none'; base-uri 'none'",
            'Referrer-Policy' => 'no-referrer',
            'X-Content-Type-Options' => 'nosniff',
            'X-Robots-Tag' => 'noindex',
            'Cache-Control' => 'no-store, private',
        ]);
    }

    /**
     * @template T
     *
     * @param  Closure(CampaignRecipient, int): T  $callback
     * @return T|null Null when the link is not valid
     */
    private function with(string $type, string $token, Closure $callback): mixed
    {
        [$recipientId, $linkId] = $this->links->read($type, $token) ?? [0, 0];
        $teamId = DB::table('campaign_recipients')->where('id', $recipientId)->value('team_id');

        return $teamId === null ? null : $this->context->run($teamId, fn () => $callback(
            CampaignRecipient::with('campaign')->findOrFail($recipientId), $linkId,
        ));
    }
}
