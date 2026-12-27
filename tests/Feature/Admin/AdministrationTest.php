<?php

use App\Admin\CompanyControl;
use App\Campaigns\CampaignControl;
use App\Enums\CampaignProblem;
use App\Enums\CampaignStatus;
use App\Enums\SendingStatus;
use App\Enums\TeamRole;
use App\Models\AbuseReport;
use App\Models\Campaign;
use App\Models\Contact;
use App\Models\Team;
use App\Models\User;
use App\Notifications\Admin\AdminAlert;
use App\Notifications\Admin\SendingStatusChanged;
use App\Tracking\TrackingLinks;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;

function administrator(): User
{
    return tap(User::factory()->withTwoFactor()->create(), fn (User $user) => $user->forceFill(['is_admin' => true])->save());
}

/** Sent emails with this many permanent bounces and complaints. */
function history(Team $team, int $sent, int $bounced = 0, int $complained = 0): Campaign
{
    $campaign = within($team, fn () => draftCampaign());
    DB::insert(
        "INSERT INTO campaign_recipients (team_id, campaign_id, contact_id, email_hash, status, sent_at, bounce_type, bounced_at, complained_at)
        SELECT ?, ?, g, lpad(g::text, 64, '0'), 'sent', ?, CASE WHEN g <= ? THEN 'permanent' END, CASE WHEN g <= ? THEN now() END, CASE WHEN g <= ? THEN now() END
        FROM generate_series(1, ?) g",
        [$team->id, $campaign->id, now()->subDay(), $bounced, $bounced, $complained, $sent],
    );

    return $campaign;
}

beforeEach(function () {
    Notification::fake();
    config(['malka.auto_suspend' => true]);
    fakeProvider();
    $this->owner = User::factory()->create();
    $this->team = readyToSend($this->owner->currentTeam);
});

it('only opens the panel for administrators with two-factor authentication', function () {
    $report = AbuseReport::create(['message' => 'Un correo que no pedí']);
    $routes = [
        ['get', route('admin.companies.index')], ['get', route('admin.companies.show', $this->team)], ['put', route('admin.companies.update', $this->team)],
        ['get', route('admin.reports.index')], ['put', route('admin.reports.update', $report)],
    ];
    $weak = User::factory()->create()->forceFill(['is_admin' => true]);
    $weak->save();

    foreach ($routes as [$method, $url]) {
        $this->{$method}($url)->assertRedirect(route('login'));
    }
    foreach ($routes as [$method, $url]) {
        $this->actingAs($this->owner)->{$method}($url)->assertNotFound();
        $this->actingAs($weak)->{$method}($url)->assertRedirect(route('security.edit'));
        $this->actingAs($weak)->json($method, $url)->assertForbidden();
    }
    expect($report->refresh()->resolved_at)->toBeNull();
});

it('shows numbers but not contacts', function () {
    within($this->team, fn () => Contact::factory()->create(['email' => 'secreta@example.com']));
    history($this->team, 1000, bounced: 25);

    $this->actingAs(administrator());
    $this->get(route('admin.companies.index', ['search' => $this->owner->email]))
        ->assertInertia(fn ($page) => $page->has('companies.data', 1)->where('companies.data.0.bounced', 25)->where('companies.data.0.atRisk', true));
    $this->get(route('admin.companies.index', ['status' => 'pending']))->assertInertia(fn ($page) => $page->has('companies.data', 0));
    $this->get(route('admin.companies.show', $this->team))
        ->assertInertia(fn ($page) => $page->where('company.contacts', 1)->where('company.sent', 1000)->has('company.domains', 1))
        ->assertDontSee('secreta@example.com');
});

it('suspends and approves a company', function () {
    $campaign = within($this->team, function () {
        Contact::factory()->create();
        $campaign = draftCampaign();
        app(CampaignControl::class)->start($campaign);

        return $campaign;
    });
    $url = route('admin.companies.update', $this->team);

    $this->actingAs(administrator())->putJson($url, ['status' => 'suspended'])->assertUnprocessable()->assertJsonValidationErrors('reason');
    $this->putJson($url, ['status' => 'pending'])->assertUnprocessable();
    $this->put($url, ['status' => 'suspended', 'reason' => 'Lista comprada', 'daily_limit' => 50])->assertSessionHasNoErrors();

    expect($this->team->refresh())->sending_status->toBe(SendingStatus::Suspended)->daily_limit->toBe(50)
        ->and($campaign->refresh()->status)->toBe(CampaignStatus::Paused);
    Notification::assertSentTo($this->owner, SendingStatusChanged::class, fn ($notification) => str_contains((string) $notification->toMail($this->owner)->render(), 'Lista comprada'));

    // The company sees why, and cannot resume on its own.
    $this->actingAs($this->owner)->get(route('dashboard', $this->team))->assertInertia(fn ($page) => $page->where('notice', fn ($notice) => str_contains($notice, 'Lista comprada')));
    $other = within($this->team, fn () => draftCampaign());
    $this->postJson(route('campaigns.start', [$this->team, $other]))->assertUnprocessable();
    $this->post(route('campaigns.resume', [$this->team, $campaign]));
    expect($campaign->refresh()->status)->toBe(CampaignStatus::Paused);

    $this->actingAs(administrator())->put($url, ['status' => 'active', 'daily_limit' => null])->assertSessionHasNoErrors();
    expect($this->team->refresh())->sending_status->toBe(SendingStatus::Active)->daily_limit->toBeNull()
        ->and(DB::table('audit_logs')->where('team_id', $this->team->id)->whereIn('action', ['sending.suspended', 'sending.approved', 'sending.daily_limit_changed'])->count())->toBe(4);
});

it('suspends on its own when there are too many bounces or complaints', function (int $sent, int $bounced, int $complained, ?CampaignProblem $problem) {
    $admin = administrator();
    history($this->team, $sent, $bounced, $complained);
    $this->artisan('malka:check-reputation')->assertSuccessful();

    expect($this->team->refresh()->sending_status_reason)->toBe($problem?->value);
    $problem === null ? Notification::assertNothingSent() : Notification::assertSentTo($admin, AdminAlert::class);
})->with([
    'clean' => [1000, 39, 0, null],
    'too few emails to judge' => [999, 500, 50, null],
    'bounces' => [1000, 40, 0, CampaignProblem::Bounces],
    'complaints' => [3000, 0, 3, CampaignProblem::Complaints],
    'two complaints' => [1000, 0, 2, null],
    'three complaints in many' => [3001, 0, 3, null],
]);

it('forgets the past when a company is approved again', function () {
    history($this->team, 1000, bounced: 100);
    $this->artisan('malka:check-reputation');
    app(CompanyControl::class)->approve($this->team->refresh());
    $this->artisan('malka:check-reputation');

    expect($this->team->refresh()->sending_status)->toBe(SendingStatus::Active);
});

it('only warns unless automatic suspension is active', function () {
    config(['malka.auto_suspend' => false]);
    history($this->team, 1000, bounced: 900, complained: 900);
    $this->artisan('malka:check-reputation')->assertSuccessful();

    expect($this->team->refresh()->sending_status)->toBe(SendingStatus::Active);
    $this->actingAs($this->owner)->get(route('dashboard', $this->team))->assertInertia(fn ($page) => $page->where('notice', fn ($notice) => $notice !== null));
});

it('asks for approval when it is configured', function () {
    $admin = administrator();
    config(['malka.require_approval' => true]);
    $this->actingAs($this->owner)->post(route('teams.store'), ['name' => 'Nueva'])->assertSessionHasNoErrors();
    $team = Team::firstWhere('name', 'Nueva');

    expect($team->sending_status)->toBe(SendingStatus::Pending);
    Notification::assertSentTo($admin, AdminAlert::class, fn ($alert) => $alert->reason === 'pending' && str_contains($alert->toMail($admin)->subject, 'Nueva'));
});

it('receives abuse reports from anybody', function () {
    $admin = administrator();
    $campaign = history($this->team, 1);
    $token = basename(app(TrackingLinks::class)->unsubscribe(DB::table('campaign_recipients')->value('id')));

    $this->get("/u/{$token}")->assertSee(route('abuse.create', ['ref' => $token]));
    $this->get(route('abuse.create', ['ref' => $token]))->assertInertia(fn ($page) => $page->component('Abuse')->where('reference', $token));
    $this->post(route('abuse.store'), ['message' => 'Nunca les di mi correo', 'reference' => $token])->assertSessionHasNoErrors();
    $this->post(route('abuse.store'), ['message' => 'Otro correo sospechoso', 'reference' => str_replace(substr($token, 0, 1), 'z', $token)])->assertSessionHasNoErrors();
    $this->postJson(route('abuse.store'), ['message' => 'x'])->assertUnprocessable();
    $this->postJson(route('abuse.store'), ['message' => 'Compre ahora barato', 'website' => 'http://spam.example'])->assertUnprocessable();

    expect(AbuseReport::orderBy('id')->get(['team_id', 'campaign_id'])->toArray())->toBe([
        ['team_id' => $this->team->id, 'campaign_id' => $campaign->id], ['team_id' => null, 'campaign_id' => null],
    ]);
    Notification::assertSentTo($admin, AdminAlert::class, 2);

    $report = AbuseReport::first();
    $this->actingAs($admin)->get(route('admin.reports.index'))->assertInertia(fn ($page) => $page->has('reports.data', 2));
    $this->put(route('admin.reports.update', $report));
    expect($report->refresh())->resolved_by->toBe($admin->id);
});

it('can require two-factor authentication from owners', function () {
    config(['malka.owners_need_two_factor' => true]);
    $this->actingAs($this->owner)->get(route('contacts.index', $this->team))->assertRedirect(route('security.edit'));
    $this->actingAs(memberOf($this->team, TeamRole::Editor))->get(route('contacts.index', $this->team))->assertOk();
    $this->actingAs(tap($this->owner)->forceFill(User::factory()->withTwoFactor()->raw(['name' => 'x', 'email' => $this->owner->email])))->get(route('contacts.index', $this->team))->assertOk();
});

it('gives the administration only from the terminal', function () {
    $this->artisan('malka:admin', ['email' => $this->owner->email])->assertSuccessful();
    expect($this->owner->refresh()->is_admin)->toBeTrue();
    $this->artisan('malka:admin', ['email' => $this->owner->email, '--remove' => true])->assertSuccessful();
    expect($this->owner->refresh()->is_admin)->toBeFalse();
    $this->artisan('malka:admin', ['email' => 'nadie@example.com'])->assertFailed();
});

it('guides the company on the first page', function () {
    $this->actingAs($this->owner)->get(route('dashboard', $this->team))->assertInertia(fn ($page) => $page
        ->where('steps', ['provider' => true, 'domain' => true, 'address' => true, 'contacts' => false, 'campaign' => false])
        ->where('numbers', ['contacts' => 0, 'sent' => 0, 'opened' => 0, 'clicked' => 0]));

    within($this->team, function () {
        Contact::factory()->create();
        app(CampaignControl::class)->start(draftCampaign());
    });
    $this->get(route('dashboard', $this->team))->assertInertia(fn ($page) => $page->where('steps', null)->has('campaigns', 1));
});
