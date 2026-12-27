<?php

use App\Models\User;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\File;

it('uses the browser language for guests', function () {
    $this->get(route('login'), ['Accept-Language' => 'es-AR,es;q=0.9'])->assertSee('<html lang="es"', false);
    $this->get(route('login'), ['Accept-Language' => 'en-US'])->assertSee('<html lang="en"', false);
});

it('falls back to the configured language', function () {
    config(['app.locale' => 'es']);

    $this->get(route('login'), ['Accept-Language' => 'fr'])->assertSee('<html lang="es"', false);
});

it('remembers the language chosen by the user', function () {
    $user = User::factory()->create();

    $this->actingAs($user)->patch(route('locale.update'), ['locale' => 'es'])->assertRedirect();

    expect($user->fresh()->locale)->toBe('es');
    $this->actingAs($user->fresh())->get(route('appearance.edit'))->assertSee('<html lang="es"', false);
});

it('rejects unknown languages', function () {
    $this->patch(route('locale.update'), ['locale' => '../../etc'])->assertSessionHasErrors('locale');
});

it('has a Spanish translation for every text', function () {
    $pattern = '/(?:\b__|\bt)\(\s*(?:\'((?:[^\'\\\\]|\\\\.)*)\'|"((?:[^"\\\\]|\\\\.)*)")/';

    $keys = collect([...File::allFiles(app_path()), ...File::allFiles(resource_path('js'))])
        ->reject(fn ($file) => preg_match('#^(routes|actions|wayfinder)[/\\\\]#', $file->getRelativePathname()) === 1)
        ->flatMap(function ($file) use ($pattern) {
            preg_match_all($pattern, $file->getContents(), $matches, PREG_SET_ORDER);

            return array_map(fn (array $match) => stripslashes($match[2] ?? $match[1]), $matches);
        })
        ->unique();

    $translated = array_keys(File::json(lang_path('es.json')));

    expect($keys->count())->toBeGreaterThan(200)
        ->and($keys->diff($translated)->values()->all())->toBe([]);
});

it('translates every framework message', function (string $file) {
    $english = require base_path("vendor/laravel/framework/src/Illuminate/Translation/lang/en/{$file}.php");
    $spanish = require lang_path("es/{$file}.php");

    $keys = fn (array $lines) => array_keys(Arr::dot(Arr::except($lines, ['custom', 'attributes'])));

    expect(array_diff($keys($english), $keys($spanish)))->toBe([]);
})->with(['auth', 'pagination', 'passwords', 'validation']);
