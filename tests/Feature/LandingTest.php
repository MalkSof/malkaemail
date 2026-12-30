<?php

use App\Models\AccessRequest;
use App\Models\User;
use App\Notifications\Admin\AccessInvitation;
use App\Notifications\Admin\AdminAlert;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Notification;

beforeEach(function () {
    config(['malka.landing' => true, 'malka.registration' => 'invite']);
    Notification::fake();
});

function askForAccess(array $data = [])
{
    return test()->post(route('access.store'), ['company' => 'Café del Sur', 'email' => 'Ana@Example.com', 'locale' => 'es', ...$data]);
}

function serverAdministrator(): User
{
    return tap(User::factory()->withTwoFactor()->create(), fn (User $user) => $user->forceFill(['is_admin' => true])->save());
}

it('has one address for each language, whatever the browser prefers', function (string $path, string $locale) {
    $this->get($path, ['Accept-Language' => $locale === 'es' ? 'en' : 'es'])
        ->assertOk()
        ->assertSee('<html lang="'.$locale.'">', false)
        ->assertSee('<title>'.e(trans('landing.title', locale: $locale)).'</title>', false)
        ->assertSee('hreflang="x-default"', false)
        ->assertDontSee('noindex')
        ->assertDontSee('landing.');
})->with([['/', 'es'], ['/en', 'en']]);

it('has the same texts in every language', function () {
    $keys = fn (string $locale) => array_keys(Arr::dot(require lang_path("{$locale}/landing.php")));

    expect($keys('es'))->toBe($keys('en'));
});

it('costs less than half of Mailchimp, also in the text of the answers', function () {
    [$free, $first] = config('malka.prices');

    foreach (array_slice(config('malka.prices'), 1) as $plan) {
        expect($plan['price'] * 2)->toBeLessThan($plan['mailchimp']);
    }
    foreach (['es', 'en'] as $locale) {
        expect(trans('landing.questions.items', locale: $locale)[0][1])
            ->toContain((string) $free['contacts'], (string) $free['emails'], 'US$ '.$first['price']);
    }
    $this->get('/')->assertSee('US$ 26,50')->assertSee('30 de diciembre de 2026');
    $this->get('/en')->assertSee('US$ 26.50')->assertSee('December 30, 2026');
});

it('tells search engines what to read', function () {
    $this->get('/robots.txt')->assertOk()->assertSee(route('sitemap'));
    $this->get('/sitemap.xml')->assertOk()->assertHeader('Content-Type', 'application/xml; charset=utf-8')->assertSee(route('home.en'));
    $this->get('/login')->assertSee('noindex');
});

it('does not exist unless it is turned on', function () {
    config(['malka.landing' => false]);

    $this->get('/')->assertRedirect('/login');
    $this->get('/en')->assertRedirect('/login');
    $this->get('/sitemap.xml')->assertNotFound();
    $this->get('/robots.txt')->assertDontSee('Sitemap');
    askForAccess()->assertForbidden();
});

it('sends users to their company and leaves the application to be shown', function () {
    $this->get('/', ['X-Inertia' => 'true'])->assertConflict()->assertHeader('X-Inertia-Location');
    $this->actingAs(User::factory()->create())->get('/')->assertRedirect('/login');
});

it('offers what the registration mode allows', function () {
    $this->get('/')->assertSee('id="access"', false)->assertDontSee(route('register'));

    config(['malka.registration' => 'open']);
    $this->get('/')->assertDontSee('id="access"', false)->assertSee(route('register'));
    askForAccess()->assertForbidden();
});

it('keeps one request for each email and does not reveal it', function () {
    $admin = serverAdministrator();

    askForAccess()->assertRedirect(url('/').'/#access')->assertSessionHas('access');
    askForAccess(['company' => 'Otra'])->assertRedirect(url('/').'/#access')->assertSessionHas('access');

    expect(AccessRequest::sole())->company->toBe('Café del Sur')->email->toBe('ana@example.com');
    Notification::assertSentToTimes($admin, AdminAlert::class, 1);
});

it('rejects incomplete requests and robots, in the language of the page', function () {
    askForAccess(['company' => '', 'locale' => 'en'])->assertRedirect(route('home.en').'#access')
        ->assertSessionHasErrors(['company' => 'The company field is required.']);
    askForAccess(['email' => 'nada'])->assertSessionHasErrors('email');
    askForAccess(['website' => 'http://spam.example'])->assertSessionHasErrors('website');

    expect(AccessRequest::count())->toBe(0);
});

it('lets only administrators read, invite and delete', function () {
    askForAccess();
    $request = AccessRequest::sole();
    $routes = [['get', route('admin.requests.index')], ['put', route('admin.requests.update', $request)], ['delete', route('admin.requests.destroy', $request)]];

    foreach ($routes as [$method, $url]) {
        $this->{$method}($url)->assertRedirect(route('login'));
    }
    $this->actingAs(User::factory()->create());
    foreach ($routes as [$method, $url]) {
        $this->{$method}($url)->assertNotFound();
    }
    expect($request->refresh()->invited_at)->toBeNull();

    $this->actingAs(serverAdministrator())->get(route('admin.requests.index'))
        ->assertInertia(fn ($page) => $page->component('admin/Requests')->has('requests.data', 1)->missing('requests.data.0.code'));
    $this->delete(route('admin.requests.destroy', $request));
    expect(AccessRequest::count())->toBe(0);
});

it('lets an invited company create its account', function () {
    askForAccess();
    $request = AccessRequest::sole();
    $this->actingAs(serverAdministrator())->put(route('admin.requests.update', $request))->assertSessionHasNoErrors();
    auth()->logout();

    $code = $request->refresh()->code;
    Notification::assertSentOnDemand(AccessInvitation::class, fn ($notification, $channels, $notifiable) => $notifiable->routes['mail'] === 'ana@example.com'
        && str_contains($notification->toMail($notifiable)->actionUrl, $code));

    $register = fn (string $email, ?string $access) => $this->post(route('register.store'), [
        'name' => 'Ana', 'email' => $email, 'password' => 'password', 'password_confirmation' => 'password', 'access' => $access,
    ]);

    $this->get(route('register', ['access' => 'x']))->assertRedirect(route('login'));
    $this->get(route('register', ['access' => $code]))->assertInertia(fn ($page) => $page->where('access.email', 'ana@example.com'));
    $register('ana@example.com', null)->assertSessionHasErrors('email');
    $register('otra@example.com', $code)->assertSessionHasErrors('email');

    $this->travel(AccessRequest::VALID_DAYS + 1)->days();
    $register('ana@example.com', $code)->assertSessionHasErrors('email');
    $this->travelBack();

    $register('ana@example.com', $code)->assertSessionHasNoErrors();
    $this->assertAuthenticated();
    expect(AccessRequest::count())->toBe(0)->and(User::where('email', 'ana@example.com')->sole()->email_verified_at)->toBeNull();
});

it('publishes the guides, and their links work', function (string $guide) {
    $html = $this->get(route('guides.show', $guide), ['Accept-Language' => 'en'])
        ->assertOk()
        ->assertSee('<html lang="es">', false)
        ->assertSee('<title>'.e(config("guides.{$guide}.title")).'</title>', false)
        ->assertDontSee('noindex')
        ->getContent();

    preg_match_all('#href="(/guias/[^"]+)"#', $html, $links);
    foreach ($links[1] as $link) {
        $this->get($link)->assertOk();
    }
    $this->get('/sitemap.xml')->assertSee(route('guides.show', $guide));
    $this->get(route('guides.index'))->assertSee(route('guides.show', $guide));
})->with(array_keys(require __DIR__.'/../../config/guides.php'));

it('does not have guides without the public page', function () {
    $this->get('/guias/otra')->assertNotFound();
    config(['malka.landing' => false]);
    $this->get(route('guides.index'))->assertNotFound();
});
