<?php

use App\Enums\SendOutcome;
use App\Enums\TeamRole;
use App\Mail\OutgoingEmail;
use App\Mail\Providers\EmailProvider;
use App\Mail\Providers\FakeProvider;
use App\Mail\Providers\ProviderFactory;
use App\Mail\Providers\SesClientFactory;
use App\Mail\SendResult;
use App\Models\Campaign;
use App\Models\SendingDomain;
use App\Models\Team;
use App\Models\User;
use App\Net\HostGuard;
use App\Tenancy\TeamContext;

function within(Team $team, Closure $callback): mixed
{
    return app(TeamContext::class)->run($team, $callback);
}

function memberOf(Team $team, TeamRole $role): User
{
    $user = User::factory()->create();
    $team->members()->attach($user, ['role' => $role->value]);

    return $user;
}

/** Remembers what it accepts and answers what the test decides. */
class ScriptedProvider extends FakeProvider
{
    /** @var list<OutgoingEmail> */
    public array $sent = [];

    /** @var list<SendResult> */
    public array $outcomes = [];

    public int $rate = 1000;

    public ?Closure $before = null;

    public function maxPerSecond(): int
    {
        return $this->rate;
    }

    public function send(OutgoingEmail $email): SendResult
    {
        $this->sent[] = $email;
        ($this->before ?? fn () => null)();

        return array_shift($this->outcomes) ?? new SendResult(SendOutcome::Accepted, 'id-'.count($this->sent));
    }
}

function fakeProvider(): ScriptedProvider
{
    $provider = new ScriptedProvider;
    app()->bind(ProviderFactory::class, fn ($app) => new class($provider, $app->make(SesClientFactory::class), $app->make(HostGuard::class), $app->make(TeamContext::class)) extends ProviderFactory
    {
        public function __construct(private ScriptedProvider $provider, SesClientFactory $ses, HostGuard $guard, TeamContext $context)
        {
            parent::__construct($ses, $guard, $context);
        }

        public function current(): ?EmailProvider
        {
            return $this->provider;
        }
    });

    return $provider;
}

/** A company with everything it needs to send. */
function readyToSend(Team $team): Team
{
    $team->update(['postal_address' => 'Calle 1']);
    within($team, fn () => SendingDomain::factory()->verified()->create(['name' => "tienda{$team->id}.example.com"]));

    return $team;
}

/** @param array<string, mixed> $attributes */
function draftCampaign(array $attributes = []): Campaign
{
    return Campaign::create([
        'name' => 'Promo',
        'subject' => 'Hola',
        'from_name' => 'Tienda',
        'from_email' => 'hola@'.SendingDomain::whereNotNull('verified_at')->value('name'),
        'locale' => 'es',
        'audience_type' => 'all',
        'mjml' => '<mjml><mj-body><mj-section><mj-column><mj-text>Hola {{first_name|vos}}</mj-text><mj-button href="https://tienda.example.com/oferta?a=1&amp;b=2">Ver</mj-button></mj-column></mj-section></mj-body></mjml>',
        ...$attributes,
    ]);
}
