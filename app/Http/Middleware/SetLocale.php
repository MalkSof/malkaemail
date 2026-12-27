<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class SetLocale
{
    /**
     * User preference, then cookie, then browser, then APP_LOCALE.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $locales = array_keys(config()->array('malka.locales'));
        $chosen = $request->user()->locale ?? $request->cookie('locale');

        if (! in_array($chosen, $locales, true)) {
            // The first option wins when the browser asks for none of them.
            $default = config()->string('app.locale');
            $chosen = $request->getPreferredLanguage([$default, ...array_diff($locales, [$default])]);
        }

        app()->setLocale((string) $chosen);

        return $next($request);
    }
}
