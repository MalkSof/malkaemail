<?php

use App\Campaigns\CampaignControl;
use App\Campaigns\Dispatcher;
use App\Enums\CampaignStatus;
use App\Enums\TeamRole;
use App\Models\Campaign;
use App\Models\Contact;
use App\Models\ContactList;
use App\Models\Template;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Sleep;

beforeEach(function () {
    Sleep::fake();
    fakeProvider();
    $this->user = User::factory()->create();
    $this->team = readyToSend($this->user->currentTeam);
});

function campaignData(array $changes = []): array
{
    return [
        'name' => 'Promo', 'subject' => 'Hola {{first_name}}', 'from_name' => 'Tienda',
        'from_email' => 'Ventas@tienda'.test()->team->id.'.example.com', 'audience_type' => 'all',
        'mjml' => '<mjml><mj-body><mj-section><mj-column><mj-text>Hola</mj-text></mj-column></mj-section></mj-body></mjml>',
        ...$changes,
    ];
}

it('goes from an idea to a report', function () {
    within($this->team, fn () => Contact::factory()->count(2)->create());
    $template = within($this->team, fn () => Template::create(['name' => 'T', 'mjml' => campaignData()['mjml']]));

    $this->actingAs($this->user)->post(route('campaigns.store', $this->team), ['name' => 'Promo', 'design' => (string) $template->id])->assertRedirect();
    $campaign = within($this->team, fn () => Campaign::sole());
    $this->get(route('campaigns.show', [$this->team, $campaign]))->assertInertia(fn ($page) => $page->component('campaigns/Edit')->where('campaign.ready', false));

    $this->put(route('campaigns.update', [$this->team, $campaign]), campaignData())->assertSessionHasNoErrors();
    $this->postJson(route('campaigns.audience', $this->team), ['type' => 'all'])->assertExactJson(['count' => 2]);
    $this->post(route('campaigns.start', [$this->team, $campaign]))->assertSessionHasNoErrors();
    app(Dispatcher::class)->tick();
    app(Dispatcher::class)->recover();

    $this->get(route('campaigns.show', [$this->team, $campaign]).'?people=sent')
        ->assertInertia(fn ($page) => $page->component('campaigns/Show')->where('counts.sent', 2)->where('campaign.status', 'completed')->has('people.data', 2));
    $this->get(route('campaigns.index', $this->team))->assertInertia(fn ($page) => $page->where('campaigns.data.0.counts.sent', 2));

    // What was sent cannot be edited or deleted.
    $this->put(route('campaigns.update', [$this->team, $campaign]), campaignData(['name' => 'Otro']));
    $this->delete(route('campaigns.destroy', [$this->team, $campaign]));
    expect($campaign->refresh()->name)->toBe('Promo');
    $this->post(route('campaigns.duplicate', [$this->team, $campaign]))->assertRedirect();
    expect(within($this->team, fn () => Campaign::latest('id')->first()->status))->toBe(CampaignStatus::Draft);
});

it('validates the draft', function (array $changes, string $error) {
    $campaign = within($this->team, fn () => draftCampaign());
    $this->actingAs($this->user)->putJson(route('campaigns.update', [$this->team, $campaign]), campaignData($changes))
        ->assertUnprocessable()->assertJsonValidationErrors($error);
})->with([
    'name' => [['name' => ''], 'name'],
    'other domain' => [['from_email' => 'a@gmail.com'], 'from_email'],
    'reply' => [['reply_to' => 'x'], 'reply_to'],
    'audience' => [['audience_type' => 'list'], 'audience_id'],
    'design' => [['mjml' => 'x'], 'mjml'],
]);

it('does not start an incomplete campaign and explains why', function () {
    $campaign = within($this->team, fn () => draftCampaign(['subject' => '']));
    $this->actingAs($this->user)->postJson(route('campaigns.start', [$this->team, $campaign]))->assertUnprocessable()->assertJsonValidationErrors('campaign');
    $this->postJson(route('campaigns.start', [$this->team, $campaign]), ['scheduled_at' => '2020-01-01T10:00:00-03:00'])->assertUnprocessable();
});

it('schedules in the time zone of the browser and can go back', function () {
    within($this->team, fn () => Contact::factory()->create());
    $campaign = within($this->team, fn () => draftCampaign());
    $date = now()->addDays(2)->setTime(10, 0);

    $this->actingAs($this->user)->post(route('campaigns.start', [$this->team, $campaign]), ['scheduled_at' => $date->format('Y-m-d\TH:i:s').'-03:00'])->assertSessionHasNoErrors();
    expect($campaign->refresh()->status)->toBe(CampaignStatus::Scheduled)
        ->and($campaign->scheduled_at->utc()->toDateTimeString())->toBe($date->addHours(3)->toDateTimeString());

    $this->post(route('campaigns.unschedule', [$this->team, $campaign]));
    expect($campaign->refresh()->status)->toBe(CampaignStatus::Draft);
});

it('pauses, resumes, cancels and resolves from the page', function () {
    within($this->team, fn () => Contact::factory()->create());
    $campaign = within($this->team, function () {
        $campaign = draftCampaign();
        app(CampaignControl::class)->start($campaign);

        return $campaign;
    });
    $this->actingAs($this->user);

    foreach (['pause' => 'paused', 'resume' => 'sending', 'cancel' => 'cancelled'] as $action => $status) {
        $this->post(route("campaigns.{$action}", [$this->team, $campaign]))->assertRedirect();
        expect($campaign->refresh()->status->value)->toBe($status);
    }

    DB::table('campaign_recipients')->update(['status' => 'uncertain']);
    $this->post(route('campaigns.resolve', [$this->team, $campaign]), ['action' => 'sent']);
    expect(DB::table('campaign_recipients')->value('status'))->toBe('sent');
    $this->postJson(route('campaigns.resolve', [$this->team, $campaign]), ['action' => 'x'])->assertUnprocessable();
});

it('separates companies and roles', function () {
    $other = readyToSend(User::factory()->create()->currentTeam);
    [$foreign, $foreignTemplate, $foreignList] = within($other, fn () => [draftCampaign(['name' => 'Ajena']), Template::create(['name' => 'A', 'mjml' => 'x']), ContactList::create(['name' => 'L'])]);
    $own = within($this->team, fn () => draftCampaign());
    $actions = ['start', 'unschedule', 'pause', 'resume', 'cancel', 'resolve', 'duplicate'];

    $this->actingAs($this->user)->get(route('campaigns.index', $this->team))->assertDontSee('Ajena');
    $this->get(route('campaigns.show', [$this->team, $foreign]))->assertNotFound();
    $this->put(route('campaigns.update', [$this->team, $foreign]), campaignData())->assertNotFound();
    $this->delete(route('campaigns.destroy', [$this->team, $foreign]))->assertNotFound();
    foreach ($actions as $action) {
        $this->post(route("campaigns.{$action}", [$this->team, $foreign]))->assertNotFound();
    }
    $this->postJson(route('campaigns.store', $this->team), ['name' => 'X', 'design' => (string) $foreignTemplate->id])->assertUnprocessable();
    $this->putJson(route('campaigns.update', [$this->team, $own]), campaignData(['audience_type' => 'list', 'audience_id' => $foreignList->id]))->assertUnprocessable();
    $this->postJson(route('campaigns.audience', $this->team), ['type' => 'list', 'id' => $foreignList->id])->assertExactJson(['count' => 0]);

    $this->actingAs(memberOf($this->team, TeamRole::Viewer));
    $this->get(route('campaigns.index', $this->team))->assertOk();
    $this->get(route('campaigns.show', [$this->team, $own]))->assertOk()->assertInertia(fn ($page) => $page->component('campaigns/Show'));
    $this->post(route('campaigns.store', $this->team), ['name' => 'X', 'design' => 'blank'])->assertForbidden();
    $this->put(route('campaigns.update', [$this->team, $own]), campaignData())->assertForbidden();
    $this->delete(route('campaigns.destroy', [$this->team, $own]))->assertForbidden();
    foreach ($actions as $action) {
        $this->post(route("campaigns.{$action}", [$this->team, $own]))->assertForbidden();
    }
});
