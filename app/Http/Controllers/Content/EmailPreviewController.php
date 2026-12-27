<?php

namespace App\Http\Controllers\Content;

use App\Email\Personalizer;
use App\Enums\SendOutcome;
use App\Http\Controllers\Controller;
use App\Http\Requests\Content\PreviewEmailRequest;
use App\Mail\OutgoingEmail;
use App\Mail\Providers\ProviderFactory;
use App\Models\SendingDomain;
use App\Models\Team;
use Illuminate\Http\JsonResponse;
use Illuminate\Validation\ValidationException;

/** Shows or sends what is in the editor, without saving it. */
class EmailPreviewController extends Controller
{
    public function show(PreviewEmailRequest $request, Team $currentTeam): JsonResponse
    {
        $email = $request->compile($request->validated('preheader'));
        $values = Personalizer::sampleFor($request->user());

        return response()->json([
            'html' => Personalizer::html($email->html, $values),
            'text' => Personalizer::text($email->text, $values),
            'clipped' => $email->isClippedByGmail(),
            'unknown' => Personalizer::unknown($email->text.' '.$request->validated('subject').' '.$request->validated('preheader')),
        ]);
    }

    /** Sends to the person who asks, never to an address they type. */
    public function send(PreviewEmailRequest $request, Team $currentTeam, ProviderFactory $providers): JsonResponse
    {
        $domain = SendingDomain::whereNotNull('verified_at')->orderBy('id')->first();
        $provider = $providers->current();

        if ($domain === null || $provider === null) {
            throw ValidationException::withMessages(['test' => __('Connect a provider and verify a domain before sending.')]);
        }

        $email = $request->compile($request->validated('preheader'));
        $user = $request->user();
        $values = [...Personalizer::sampleFor($user), Personalizer::UNSUBSCRIBE => config()->string('app.url')];

        $result = $provider->send(new OutgoingEmail(
            fromEmail: "test@{$domain->name}",
            fromName: $currentTeam->name,
            to: $user->email,
            subject: '['.__('Test').'] '.Personalizer::subject($request->validated('subject') ?? __('No subject'), $values),
            html: Personalizer::html($email->html, $values),
            text: Personalizer::text($email->text, $values),
        ));

        if ($result->outcome !== SendOutcome::Accepted) {
            throw ValidationException::withMessages(['test' => __('The provider did not confirm the test email.')]);
        }

        return response()->json(['message' => __('Test sent to :email.', ['email' => $user->email])]);
    }
}
