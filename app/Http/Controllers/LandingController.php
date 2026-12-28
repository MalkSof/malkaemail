<?php

namespace App\Http\Controllers;

use App\Enums\RegistrationMode;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\View\View;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response as BaseResponse;

/** The public page. It is Blade, not Vue, so that search engines get the text without running code. */
class LandingController extends Controller
{
    public function show(Request $request, string $locale): View|RedirectResponse|BaseResponse
    {
        if (! config()->boolean('malka.landing') || $request->user() !== null) {
            return to_route('login');
        }

        // For example, after logging out: the application cannot show this page inside itself.
        if ($request->hasHeader('X-Inertia')) {
            return Inertia::location(self::url($locale));
        }

        // Each address has one language, whatever the browser prefers.
        app()->setLocale($locale);

        return view('landing.show', [
            'locale' => $locale,
            'url' => self::url($locale),
            'urls' => ['es' => self::url('es'), 'en' => self::url('en')],
            'takesRequests' => self::takesRequests(),
            'canRegister' => RegistrationMode::current() === RegistrationMode::Open,
            'guides' => config()->array('guides'),
            'sourceUrl' => config()->string('malka.source_url'),
        ]);
    }

    public function robots(): Response
    {
        $lines = ['User-agent: *', 'Disallow:'];

        if (config()->boolean('malka.landing')) {
            array_push($lines, '', 'Sitemap: '.route('sitemap'));
        }

        return response(implode("\n", $lines)."\n")->header('Content-Type', 'text/plain; charset=utf-8');
    }

    public function sitemap(): Response
    {
        abort_unless(config()->boolean('malka.landing'), 404);

        return response()
            ->view('landing.sitemap', ['urls' => ['es' => self::url('es'), 'en' => self::url('en')], 'guides' => config()->array('guides')])
            ->header('Content-Type', 'application/xml; charset=utf-8');
    }

    public static function url(string $locale): string
    {
        return $locale === 'en' ? route('home.en') : url('/').'/';
    }

    /** The form only makes sense if an administrator has to invite. */
    public static function takesRequests(): bool
    {
        return config()->boolean('malka.landing') && RegistrationMode::current() === RegistrationMode::Invite;
    }
}
