<?php

use App\Enums\TeamRole;
use App\Models\ProviderConnection;
use App\Models\SendingDomain;
use App\Models\Team;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Tests\Support\FakeDns;
use Tests\Support\FakeSes;

beforeEach(function () {
    $this->dns = FakeDns::install();
    $this->ses = FakeSes::install();
    $this->owner = User::factory()->create();
    $this->team = $this->owner->currentTeam;
});

function connectSmtp(Team $team): void
{
    within($team, fn () => ProviderConnection::create(['type' => 'smtp', 'settings' => ['host' => 'smtp.example', 'port' => 587, 'username' => 'u', 'password' => 'old-secret']]));
}

function publish(FakeDns $dns, SendingDomain $domain): void
{
    $dns->txt[$domain->ownershipRecordName()] = [$domain->ownershipRecordValue()];
    $dns->txt["{$domain->dkim_selector}._domainkey.{$domain->name}"] = ['v=DKIM1; k=rsa; p=MIIB'];
}

const SES_INPUT = ['type' => 'ses', 'region' => 'us-east-1', 'key' => 'AKIAEXAMPLEEXAMPLE', 'secret' => 'very-secret-value'];

it('connects SES, encrypts the secret and never returns it', function () {
    $this->ses->answer(['SendingEnabled' => true]);

    $this->actingAs($this->owner)->put(route('teams.provider.update', $this->team), SES_INPUT)->assertSessionHasNoErrors();

    expect(DB::table('provider_connections')->value('settings'))->not->toContain('very-secret-value');
    $this->get(route('teams.sending', $this->team))
        ->assertOk()
        ->assertDontSee('very-secret-value')
        ->assertDontSee('AKIAEXAMPLEEXAMPLE')
        ->assertInertia(fn ($page) => $page->component('teams/Sending')->where('connection.key', '••••MPLE'));
    expect(DB::table('audit_logs')->where('action', 'provider.connected')->value('properties'))->not->toContain('secret');
});

it('does not save credentials that fail', function () {
    $this->ses->fail('AccessDeniedException', 403);

    $this->actingAs($this->owner)->put(route('teams.provider.update', $this->team), SES_INPUT)->assertSessionHasErrors('type');
    expect(DB::table('provider_connections')->count())->toBe(0);
});

it('rejects invalid provider data', function (array $input, string $field) {
    $this->actingAs($this->owner)->put(route('teams.provider.update', $this->team), $input)->assertSessionHasErrors($field);
})->with([
    'region used as a host' => [['region' => 'evil.example/#'] + SES_INPUT, 'region'],
    'fake provider' => [['type' => 'fake'], 'type'],
    'other port' => [['type' => 'smtp', 'host' => 'smtp.example', 'port' => 6379], 'port'],
    'internal host' => [['type' => 'smtp', 'host' => '169.254.169.254', 'port' => 25], 'type'],
]);

it('does not send the saved password to another server', function () {
    connectSmtp($this->team);

    $this->actingAs($this->owner)->put(route('teams.provider.update', $this->team), [
        'type' => 'smtp', 'host' => 'attacker.example', 'port' => 587, 'username' => 'u', 'password' => '',
    ])->assertSessionHasErrors('password');
});

it('keeps the provider out of reach when the platform provides it', function () {
    config(['malka.platform_provider' => 'fake']);

    $this->actingAs($this->owner)->put(route('teams.provider.update', $this->team), SES_INPUT)->assertForbidden();
});

it('hides sending settings from editors and viewers', function (TeamRole $role) {
    $user = User::factory()->create();
    $this->team->members()->attach($user, ['role' => $role->value]);
    $domain = within($this->team, fn () => SendingDomain::factory()->create());

    $this->actingAs($user);
    $this->get(route('teams.sending', $this->team))->assertForbidden();
    $this->put(route('teams.provider.update', $this->team), SES_INPUT)->assertForbidden();
    $this->delete(route('teams.provider.destroy', $this->team))->assertForbidden();
    $this->post(route('teams.domains.store', $this->team), ['name' => 'a.example'])->assertForbidden();
    $this->post(route('teams.domains.check', [$this->team, $domain]))->assertForbidden();
    $this->post(route('teams.domains.test', [$this->team, $domain]))->assertForbidden();
    $this->delete(route('teams.domains.destroy', [$this->team, $domain]))->assertForbidden();
})->with([[TeamRole::Editor], [TeamRole::Viewer]]);

it('cannot reach a domain of another company through its own', function () {
    $foreign = within(User::factory()->create()->currentTeam, fn () => SendingDomain::factory()->create());

    $this->actingAs($this->owner);
    $this->post(route('teams.domains.check', [$this->team, $foreign]))->assertNotFound();
    $this->post(route('teams.domains.test', [$this->team, $foreign]))->assertNotFound();
    $this->delete(route('teams.domains.destroy', [$this->team, $foreign]))->assertNotFound();
    expect(DB::table('sending_domains')->count())->toBe(1);
});

it('validates domain names', function (string $name) {
    $this->actingAs($this->owner)->post(route('teams.domains.store', $this->team), ['name' => $name])->assertSessionHasErrors('name');
})->with(['localhost', '10.0.0.1', 'a b.example', 'https://tienda.example', '-a.example', '']);

it('normalizes domain names', function () {
    $this->actingAs($this->owner)->post(route('teams.domains.store', $this->team), ['name' => ' Ñandú.Example. ', 'dkim_selector' => 's1'])->assertSessionHasNoErrors();

    expect(DB::table('sending_domains')->value('name'))->toBe('xn--and-6ma2c.example');
});

it('requires both ownership and DKIM', function () {
    connectSmtp($this->team);
    $this->actingAs($this->owner)->post(route('teams.domains.store', $this->team), ['name' => 'tienda.example', 'dkim_selector' => 's1']);
    $domain = within($this->team, fn () => SendingDomain::first());
    $check = fn () => $this->post(route('teams.domains.check', [$this->team, $domain]));
    $verified = fn () => DB::table('sending_domains')->value('verified_at') !== null;

    publish($this->dns, $domain);
    $ownership = $this->dns->txt[$domain->ownershipRecordName()];
    $this->dns->txt[$domain->ownershipRecordName()] = ['malkamail-verification=other'];
    $check();
    expect($verified())->toBeFalse();

    $this->dns->txt[$domain->ownershipRecordName()] = $ownership;
    $check();
    expect($verified())->toBeTrue();

    // A failed lookup keeps it. A missing record does not.
    $this->dns->txt[$domain->ownershipRecordName()] = null;
    $check();
    expect($verified())->toBeTrue();

    $this->dns->txt[$domain->ownershipRecordName()] = [];
    $check();
    expect($verified())->toBeFalse();
});

it('lets only one company verify a domain', function () {
    within(User::factory()->create()->currentTeam, fn () => SendingDomain::factory()->verified()->create(['name' => 'tienda.example']));
    connectSmtp($this->team);
    $mine = within($this->team, fn () => SendingDomain::factory()->create(['name' => 'tienda.example', 'dkim_selector' => 's1']));
    publish($this->dns, $mine);

    $this->actingAs($this->owner)->post(route('teams.domains.check', [$this->team, $mine]))->assertRedirect();

    $row = DB::table('sending_domains')->find($mine->id);
    expect($row->verified_at)->toBeNull()->and($row->in_conflict)->toBeTrue();
});

it('sends the test only from verified domains and to the person who asks', function () {
    config(['malka.platform_provider' => 'ses']);
    [$pending, $verified] = within($this->team, fn () => [SendingDomain::factory()->create(), SendingDomain::factory()->verified()->create()]);
    $this->ses->answer(['MessageId' => '1']);

    $this->actingAs($this->owner)->post(route('teams.domains.test', [$this->team, $pending]))->assertStatus(422);
    $this->post(route('teams.domains.test', [$this->team, $verified]), ['to' => 'victim@example.com'])->assertRedirect();

    expect($this->ses->operations())->toBe(['SendEmail'])
        ->and($this->ses->commands[0]['Destination']['ToAddresses'])->toBe([$this->owner->email]);
});

it('restarts verification when the provider changes', function () {
    within($this->team, fn () => SendingDomain::factory()->verified()->create());
    $foreign = within(User::factory()->create()->currentTeam, fn () => SendingDomain::factory()->verified()->create());
    $this->ses->answer(['SendingEnabled' => true]);

    $this->actingAs($this->owner)->put(route('teams.provider.update', $this->team), SES_INPUT);

    expect(DB::table('sending_domains')->whereNotNull('verified_at')->pluck('id')->all())->toBe([$foreign->id]);
});

it('only deletes shared identities nobody else uses', function () {
    config(['malka.platform_provider' => 'ses']);
    $mine = within($this->team, fn () => SendingDomain::factory()->create(['name' => 'tienda.example']));
    $other = User::factory()->create();
    $theirs = within($other->currentTeam, fn () => SendingDomain::factory()->create(['name' => 'tienda.example']));
    $this->ses->answer(['Tags' => [['Key' => 'malka-mail', 'Value' => 'domain']]])->answer();

    $this->actingAs($this->owner)->delete(route('teams.domains.destroy', [$this->team, $mine]));
    expect($this->ses->operations())->toBe([]);

    $this->actingAs($other)->delete(route('teams.domains.destroy', [$other->currentTeam, $theirs]));
    expect($this->ses->operations())->toBe(['GetEmailIdentity', 'DeleteEmailIdentity']);
});

it('erases credentials and domains with the company', function () {
    $team = Team::factory()->create();
    $team->members()->attach($this->owner, ['role' => TeamRole::Owner->value]);
    connectSmtp($team);
    within($team, fn () => SendingDomain::factory()->verified()->create());

    $this->actingAs($this->owner)->delete(route('teams.destroy', $team), ['name' => $team->name])->assertSessionHasNoErrors();

    expect(DB::table('provider_connections')->count())->toBe(0)->and(DB::table('sending_domains')->count())->toBe(0);
});

it('checks due domains of every company, even if one fails', function () {
    $broken = User::factory()->create()->currentTeam;
    within($broken, function () {
        ProviderConnection::create(['type' => 'ses', 'settings' => SES_INPUT]);
        SendingDomain::factory()->create();
    });
    $this->ses->fail('AccessDeniedException', 403);
    connectSmtp($this->team);
    $domain = within($this->team, fn () => SendingDomain::factory()->create(['dkim_selector' => 's1']));
    publish($this->dns, $domain);

    $this->artisan('malka:check-domains')->assertSuccessful();

    expect(DB::table('sending_domains')->whereNotNull('verified_at')->pluck('id')->all())->toBe([$domain->id]);
    expect(DB::table('audit_logs')->where('action', 'domain.verified')->value('team_id'))->toBe($this->team->id);
});
