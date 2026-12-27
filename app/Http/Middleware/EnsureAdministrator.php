<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

/** Only administrators of the server, and always with two-factor authentication. */
class EnsureAdministrator
{
    /** @param Closure(Request): Response $next */
    public function handle(Request $request, Closure $next): Response
    {
        // 404: the panel does not announce itself.
        abort_unless($request->user()?->is_admin === true, 404);

        if (! $request->user()->hasEnabledTwoFactorAuthentication()) {
            return self::askForTwoFactor($request);
        }

        return $next($request);
    }

    public static function askForTwoFactor(Request $request): Response
    {
        abort_if($request->expectsJson() && ! $request->inertia(), 403, __('Activate two-factor authentication to continue.'));
        Inertia::flash('toast', ['type' => 'warning', 'message' => __('Activate two-factor authentication to continue.')]);

        return redirect()->route('security.edit')->setStatusCode(303);
    }
}
