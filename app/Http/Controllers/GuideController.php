<?php

namespace App\Http\Controllers;

use Illuminate\Support\Arr;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Illuminate\View\View;

/** Articles that bring people from search engines. They are only in Spanish. */
class GuideController extends Controller
{
    public function index(): View
    {
        $this->prepare();

        return view('landing.guides', ['guides' => config()->array('guides')]);
    }

    public function show(string $guide): View
    {
        $this->prepare();
        $guides = config()->array('guides');

        return view('landing.guide', [
            'url' => route('guides.show', $guide),
            'guide' => $guides[$guide],
            'html' => Str::markdown(File::get(resource_path("guides/{$guide}.md")), ['html_input' => 'strip']),
            'guides' => Arr::except($guides, $guide),
        ]);
    }

    private function prepare(): void
    {
        abort_unless(config()->boolean('malka.landing'), 404);
        app()->setLocale('es');
    }
}
