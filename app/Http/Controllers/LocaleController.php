<?php

namespace App\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class LocaleController extends Controller
{
    public function __invoke(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'locale' => ['required', 'string', Rule::in(array_keys(config()->array('malka.locales')))],
        ]);

        $request->user()?->update($validated);

        return back()->withCookie(cookie()->forever('locale', $validated['locale']));
    }
}
