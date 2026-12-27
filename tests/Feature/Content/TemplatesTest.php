<?php

use App\Email\CompiledEmail;
use App\Email\EmailCompiler;
use App\Email\Personalizer;
use App\Email\Starters;
use App\Enums\SendOutcome;
use App\Enums\TeamRole;
use App\Mail\OutgoingEmail;
use App\Mail\Providers\ProviderFactory;
use App\Mail\Providers\SmtpProvider;
use App\Mail\SendResult;
use App\Models\Contact;
use App\Models\CustomField;
use App\Models\Media;
use App\Models\SendingDomain;
use App\Models\Team;
use App\Models\Template;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

const DESIGN = '<mjml><mj-body><mj-section><mj-column><mj-text>Hola {{first_name|vos}}</mj-text></mj-column></mj-section></mj-body></mjml>';

function design(string $inside): string
{
    return "<mjml><mj-body><mj-section><mj-column>{$inside}</mj-column></mj-section></mj-body></mjml>";
}

function compileDesign(string $mjml, ?Team $team = null): CompiledEmail
{
    return app(EmailCompiler::class)->compile($mjml, $team ?? new Team(['name' => 'Tienda', 'postal_address' => 'Calle 1']), 'es');
}

beforeEach(function () {
    Storage::fake('local');
    $this->user = User::factory()->create();
    $this->team = $this->user->currentTeam;
});

it('creates, edits, duplicates and deletes a template', function () {
    $this->actingAs($this->user)->post(route('templates.store', $this->team), ['name' => 'Boletín', 'starter' => 'newsletter'])->assertRedirect();
    $template = within($this->team, fn () => Template::sole());

    $this->get(route('templates.edit', [$this->team, $template]))->assertOk();
    $this->put(route('templates.update', [$this->team, $template]), ['name' => 'Otro', 'mjml' => design('<mj-raw>x</mj-raw><mj-text>Hola<script>alert(1)</script></mj-text>')])->assertSessionHasNoErrors();

    $template->refresh();
    expect($template->name)->toBe('Otro')
        ->and($template->mjml)->toBe('<mjml><mj-body><mj-section><mj-column><mj-text>Hola</mj-text></mj-column></mj-section></mj-body></mjml>');

    $this->post(route('templates.duplicate', [$this->team, $template]))->assertRedirect();
    $this->delete(route('templates.destroy', [$this->team, $template]))->assertRedirect();
    expect(within($this->team, fn () => Template::pluck('name')->all()))->toHaveCount(1);
});

it('rejects invalid templates', function (array $data, string $error) {
    $template = within($this->team, fn () => Template::create(['name' => 'A', 'mjml' => DESIGN]));

    $this->actingAs($this->user)
        ->putJson(route('templates.update', [$this->team, $template]), $data + ['name' => 'A', 'mjml' => DESIGN])
        ->assertUnprocessable()->assertJsonValidationErrors($error);
})->with([
    'no name' => [['name' => ''], 'name'],
    'not a design' => [['mjml' => '<p>Hola</p>'], 'mjml'],
    'empty' => [['mjml' => '<mjml><mj-body></mj-body></mjml>'], 'mjml'],
    'too long' => [['mjml' => str_repeat('a', 500001)], 'mjml'],
    'too deep' => [['mjml' => fn () => design('<mj-text>'.str_repeat('<b>', 50).'</mj-text>')], 'mjml'],
]);

it('separates companies and roles', function () {
    $other = User::factory()->create()->currentTeam;
    [$template, $media] = within($other, fn () => [
        Template::create(['name' => 'Ajena', 'mjml' => DESIGN]),
        Media::create(['file' => 'a.png', 'original_name' => 'ajena.png', 'width' => 1, 'height' => 1, 'bytes' => 1]),
    ]);

    $this->actingAs($this->user);
    $this->get(route('templates.index', $this->team))->assertOk()->assertDontSee('Ajena')->assertDontSee('ajena.png');
    $this->get(route('templates.edit', [$this->team, $template]))->assertNotFound();
    $this->put(route('templates.update', [$this->team, $template]), ['name' => 'X', 'mjml' => DESIGN])->assertNotFound();
    $this->post(route('templates.duplicate', [$this->team, $template]))->assertNotFound();
    $this->delete(route('templates.destroy', [$this->team, $template]))->assertNotFound();
    $this->delete(route('images.destroy', [$this->team, $media]))->assertNotFound();
    $this->getJson(route('images.index', $this->team))->assertOk()->assertExactJson([]);

    $own = within($this->team, fn () => Template::create(['name' => 'Propia', 'mjml' => DESIGN]));
    $this->actingAs(memberOf($this->team, TeamRole::Viewer));
    $this->get(route('templates.index', $this->team))->assertOk();
    $this->post(route('templates.store', $this->team), ['name' => 'X', 'starter' => 'blank'])->assertForbidden();
    $this->get(route('templates.edit', [$this->team, $own]))->assertForbidden();
    $this->put(route('templates.update', [$this->team, $own]), ['name' => 'X', 'mjml' => DESIGN])->assertForbidden();
    $this->post(route('templates.duplicate', [$this->team, $own]))->assertForbidden();
    $this->delete(route('templates.destroy', [$this->team, $own]))->assertForbidden();
    $this->postJson(route('email.preview', $this->team), ['mjml' => DESIGN])->assertForbidden();
    $this->postJson(route('email.test', $this->team), ['mjml' => DESIGN])->assertForbidden();
    $this->getJson(route('images.index', $this->team))->assertForbidden();
    $this->postJson(route('images.store', $this->team), ['file' => UploadedFile::fake()->image('a.png')])->assertForbidden();
});

it('removes everything that is not allowed from a design', function (string $inside, array $absent) {
    $email = compileDesign(design("{$inside}<mj-text>fin</mj-text>"));
    $output = strtolower($email->mjml.substr($email->html, (int) strpos($email->html, '<body')));

    foreach ($absent as $text) {
        expect($output)->not->toContain($text);
    }
    expect($output)->toContain('fin');
})->with([
    'script' => ['<mj-text><script>evil()</script><img src=x onerror=evil()></mj-text>', ['evil', '<script', 'onerror']],
    'raw' => ['<mj-raw><b>evil</b></mj-raw>', ['evil']],
    'include' => ['<mj-include path="/etc/passwd"></mj-include>', ['passwd']],
    'javascript link' => ['<mj-button href="javascript:evil()">x</mj-button><mj-text><a href="java&#10;script:evil()">x</a></mj-text>', ['evil', 'script:']],
    'attribute breakout' => ['<mj-text color="red&quot; onclick=&quot;evil()">x</mj-text>', ['evil', 'onclick']],
    'css url' => ['<mj-text><p style="background-color:url(https://evil.example);color:expression(evil)">x</p></mj-text>', ['evil']],
    'plain http image' => ['<mj-image src="http://evil.example/a.png"></mj-image>', ['evil']],
    'data image' => ['<mj-image src="data:text/html,evil"></mj-image>', ['evil']],
    'encoded tag' => ['<mj-text>&lt;script&gt;x&lt;/script&gt;</mj-text>', ['<script']],
    'form' => ['<mj-text><form action="https://evil.example"><input name="x"></form></mj-text>', ['evil', '<form', '<input']],
    'comment' => ['<mj-text><!--[if mso]><b>evil</b><![endif]--></mj-text>', ['evil']],
    'variable in link' => ['<mj-button href="https://a.example/{{email}}">x</mj-button>', ['a.example']],
]);

it('adds the legal footer and a text version', function () {
    config(['malka.powered_by' => true]);
    $team = new Team(['name' => 'Tienda <b> {{email}}', 'postal_address' => 'Calle 1']);
    $email = compileDesign(design('<mj-text>Hola</mj-text><mj-button href="https://a.example/x">Ver</mj-button>'), $team);

    expect($email->html)->toContain('Tienda &lt;b&gt; email', 'Calle 1', 'href="{{unsubscribe_url}}"', 'Enviado con Malka Mail')
        ->and($email->text)->toContain('Hola', 'Ver: https://a.example/x', '{{unsubscribe_url}}')
        ->and($email->mjml)->not->toContain('Calle 1');
});

it('compiles every starter in every language', function (string $locale, string $name) {
    expect(compileDesign(Starters::mjml($name, $locale))->isClippedByGmail())->toBeFalse();
})->with(['es', 'en'])->with(Starters::NAMES);

it('personalizes without letting contact data add HTML or headers', function () {
    $values = within($this->team, function () {
        CustomField::create(['name' => 'Ciudad', 'key' => 'ciudad', 'type' => 'text']);
        $contact = Contact::factory()->create(['first_name' => '<b>Ana</b>', 'last_name' => null, 'fields' => ['ciudad' => "Rosario\r\nBcc: x@example.com", 'alta' => '2026-12-31', 'vip' => true]]);

        return Personalizer::valuesFor($contact);
    });

    expect(Personalizer::html('{{ first_name }} {{last_name | vos}}{{nada}}', $values))->toBe('&lt;b&gt;Ana&lt;/b&gt; vos')
        ->and(Personalizer::text('{{alta}} {{vip}}', $values))->toBe('31/12/2026 '.__('Yes'))
        ->and(Personalizer::subject('{{ciudad}}', $values))->toBe('Rosario Bcc: x@example.com')
        // Data that looks like a variable is not replaced again.
        ->and(Personalizer::text('{{first_name}}', ['first_name' => '{{email}}', 'email' => 'x']))->toBe('{{email}}')
        ->and(within($this->team, fn () => Personalizer::unknown('{{ciudad}} {{otra}} {{unsubscribe_url}}')))->toBe(['otra']);
});

it('previews without saving', function () {
    $this->actingAs($this->user)
        ->postJson(route('email.preview', $this->team), ['mjml' => DESIGN, 'subject' => '{{apodo}}', 'preheader' => 'Mirá'])
        ->assertOk()->assertJsonPath('unknown', ['apodo'])->assertJsonPath('clipped', false)
        ->assertSee('Mir', false);
});

it('sends the test only to whoever asks and only with a verified domain', function () {
    $this->actingAs($this->user)->postJson(route('email.test', $this->team), ['mjml' => DESIGN])
        ->assertUnprocessable()->assertJsonValidationErrors('test');

    within($this->team, fn () => (new SendingDomain)->forceFill(['name' => 'tienda.example.com', 'ownership_token' => 'x', 'verified_at' => now()])->save());
    $sent = null;
    $provider = Mockery::mock(SmtpProvider::class);
    $provider->shouldReceive('send')->once()->andReturnUsing(function (OutgoingEmail $email) use (&$sent) {
        $sent = $email;

        return new SendResult(SendOutcome::Accepted, 'id');
    });
    $this->mock(ProviderFactory::class)->shouldReceive('current')->andReturn($provider);

    $this->postJson(route('email.test', $this->team), ['mjml' => DESIGN, 'subject' => 'Hola', 'to' => 'otro@example.com'])->assertOk();
    expect($sent->to)->toBe($this->user->email)->and($sent->fromEmail)->toBe('test@tienda.example.com')
        ->and($sent->html)->not->toContain('{{');
});

it('re-encodes images, serves them publicly and deletes them', function () {
    $file = UploadedFile::fake()->image('foto.jpg', 2000, 1000);
    // Something hidden after the end of the image.
    file_put_contents($file->getRealPath(), '<?php evil();', FILE_APPEND);

    $image = $this->actingAs($this->user)->postJson(route('images.store', $this->team), ['file' => $file])
        ->assertCreated()->assertJsonPath('width', 1600)->assertJsonPath('height', 800)->json();
    $media = within($this->team, fn () => Media::sole());
    expect(Media::disk()->get("media/{$media->file}"))->not->toContain('evil');

    auth()->logout();
    $response = $this->get($image['src'])->assertOk()->assertHeader('Content-Type', 'image/jpeg');
    expect($response->headers->getCookies())->toBe([]);

    $this->actingAs($this->user)->delete(route('images.destroy', [$this->team, $media]))->assertRedirect();
    $this->get($image['src'])->assertNotFound();
});

it('rejects files that are not safe images', function (Closure $file) {
    $this->actingAs($this->user)->postJson(route('images.store', $this->team), ['file' => $file()])
        ->assertUnprocessable()->assertJsonValidationErrors('file');
})->with([
    'svg' => fn () => UploadedFile::fake()->createWithContent('a.svg', '<svg xmlns="http://www.w3.org/2000/svg"><script/></svg>'),
    'html' => fn () => UploadedFile::fake()->createWithContent('a.png', '<html></html>'),
    'truncated' => fn () => UploadedFile::fake()->createWithContent('a.png', substr((string) UploadedFile::fake()->image('b.png', 50, 50)->get(), 0, 40)),
    'huge' => fn () => UploadedFile::fake()->createWithContent('a.png', "\x89PNG\r\n\x1a\n\0\0\0\rIHDR".pack('NN', 60000, 60000)."\x08\x02\0\0\0\0\0\0\0"),
]);

it('limits the space for images', function () {
    config(['malka.max_media_mb' => 0]);
    $this->actingAs($this->user)->postJson(route('images.store', $this->team), ['file' => UploadedFile::fake()->image('a.png')])
        ->assertUnprocessable();
});

it('erases the content of deleted companies', function () {
    within($this->team, function () {
        Template::create(['name' => 'A', 'mjml' => DESIGN]);
        Media::create(['file' => 'a.png', 'original_name' => 'a', 'width' => 1, 'height' => 1, 'bytes' => 1]);
    });
    Media::disk()->put('media/a.png', 'x');
    $this->team->delete();

    $this->artisan('malka:maintenance')->assertSuccessful();
    expect(DB::table('templates')->count())->toBe(0)->and(DB::table('media')->count())->toBe(0)
        ->and(Media::disk()->exists('media/a.png'))->toBeFalse();
});

it('sends guests to the login', function () {
    $this->get(route('templates.index', $this->team))->assertRedirect(route('login'));
    $this->post(route('images.store', $this->team))->assertRedirect(route('login'));
});

it('saves the postal address with the company', function () {
    $this->actingAs($this->user)->patch(route('teams.update', $this->team), ['name' => 'Tienda', 'postal_address' => 'Calle 1'])->assertSessionHasNoErrors();
    expect($this->team->refresh()->postal_address)->toBe('Calle 1');
});
