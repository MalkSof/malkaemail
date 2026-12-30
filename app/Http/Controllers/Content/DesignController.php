<?php

namespace App\Http\Controllers\Content;

use App\Email\EmailCompiler;
use App\Email\InvalidDesign;
use App\Email\Personalizer;
use App\Email\Starters;
use App\Http\Controllers\Controller;
use App\Models\Team;
use App\Models\Template;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Gate;

/** The picture of a template, or of a design ready to use, to choose it by sight. */
class DesignController extends Controller
{
    public function show(Request $request, Team $currentTeam, string $design, EmailCompiler $compiler): JsonResponse
    {
        Gate::authorize('viewContent', $currentTeam);

        $locale = app()->getLocale();
        $mjml = in_array($design, Starters::NAMES, true)
            ? Starters::mjml($design, $locale)
            : Template::findOrFail((int) $design)->mjml;

        // Compiling starts a process. The key changes with anything that is seen.
        $key = 'design:'.hash('sha256', serialize([$currentTeam->id, $currentTeam->name, $currentTeam->postal_address, $locale, $mjml]));

        try {
            $html = Cache::remember($key, now()->addMonth(), fn (): string => $compiler->compile($mjml, $currentTeam, $locale)->html);
        } catch (InvalidDesign $error) {
            abort(422, $error->getMessage());
        }

        return response()->json(['html' => Personalizer::html($html, Personalizer::sampleFor($request->user()))]);
    }
}
