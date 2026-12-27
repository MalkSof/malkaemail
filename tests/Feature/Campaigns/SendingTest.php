<?php

use App\Campaigns\CampaignControl;
use App\Campaigns\DailyLimit;
use App\Campaigns\Dispatcher;
use App\Campaigns\SendingChannel;
use App\Contacts\Suppressions;
use App\Enums\CampaignProblem;
use App\Enums\CampaignStatus;
use App\Enums\RecipientStatus;
use App\Enums\SendingStatus;
use App\Enums\SendOutcome;
use App\Enums\SuppressionReason;
use App\Jobs\PrepareCampaign;
use App\Jobs\SendCampaignEmail;
use App\Mail\OutgoingEmail;
use App\Mail\SendResult;
use App\Models\Campaign;
use App\Models\CampaignRecipient;
use App\Models\Contact;
use App\Models\ContactList;
use App\Models\Team;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Sleep;

beforeEach(function () {
    Sleep::fake();
    $this->provider = fakeProvider();
    $this->team = readyToSend(User::factory()->create()->currentTeam);
});

function statuses(Campaign $campaign): array
{
    return DB::table('campaign_recipients')->where('campaign_id', $campaign->id)->orderBy('id')->pluck('status')->countBy()->all();
}

/** Ticks until there is nothing left to do. */
function deliver(int $ticks = 5): void
{
    for ($i = 0; $i < $ticks; $i++) {
        app(Dispatcher::class)->tick();
    }
    app(Dispatcher::class)->recover();
}

function startCampaign(Team $team, int $contacts = 3, array $attributes = []): Campaign
{
    return within($team, function () use ($contacts, $attributes) {
        Contact::factory()->count($contacts)->create();
        $campaign = draftCampaign($attributes);
        expect(app(CampaignControl::class)->start($campaign))->toBeTrue();

        return $campaign->refresh();
    });
}

it('sends a campaign once to each contact', function () {
    $campaign = startCampaign($this->team);
    expect($campaign->status)->toBe(CampaignStatus::Sending)->and($campaign->recipients_count)->toBe(3);

    deliver();

    expect($this->provider->sent)->toHaveCount(3)
        ->and(collect($this->provider->sent)->pluck('to')->unique())->toHaveCount(3)
        ->and(statuses($campaign))->toBe(['sent' => 3])
        ->and($campaign->refresh()->status)->toBe(CampaignStatus::Completed)
        ->and(DailyLimit::usedToday($this->team->id))->toBe(3);
});

it('personalizes and signs each email', function () {
    $campaign = within($this->team, function () {
        Contact::factory()->create(['email' => 'ana@example.com', 'first_name' => 'Ana <3']);

        return draftCampaign(['subject' => 'Hola {{first_name}}', 'reply_to' => 'ventas@tienda.example.com']);
    });
    within($this->team, fn () => app(CampaignControl::class)->start($campaign));
    deliver();

    /** @var OutgoingEmail $email */
    $email = $this->provider->sent[0];
    expect($email->subject)->toBe('Hola Ana <3')
        ->and($email->html)->toContain('Ana &lt;3', '/t/c/', '/t/o/', '/u/', 'Calle 1')->not->toContain('{{', 'https://tienda.example.com/oferta')
        ->and($email->text)->toContain('https://tienda.example.com/oferta', '/u/')
        ->and($email->headers['List-Unsubscribe-Post'])->toBe('List-Unsubscribe=One-Click')
        ->and($email->replyTo)->toBe('ventas@tienda.example.com');
    $mime = $email->toMime()->toString();
    expect($mime)->toContain('List-Unsubscribe: <http', 'Reply-To: ventas@tienda.example.com');
});

it('never calls the provider twice when a job is repeated', function () {
    Queue::fake([SendCampaignEmail::class]);
    $campaign = startCampaign($this->team, 1);
    app(Dispatcher::class)->tick();
    $recipient = DB::table('campaign_recipients')->sole();

    $job = new SendCampaignEmail($this->team->id, $recipient->id);
    app()->call([$job, 'handle']);
    app()->call([$job, 'handle']);

    expect($this->provider->sent)->toHaveCount(1)->and(statuses($campaign))->toBe(['sent' => 1]);
});

it('does not repeat recipients when the preparation runs twice', function () {
    $campaign = startCampaign($this->team);
    DB::table('campaigns')->update(['status' => 'preparing']);

    app()->call([new PrepareCampaign($this->team->id, $campaign->id), 'handle']);
    app()->call([new PrepareCampaign($this->team->id, $campaign->id), 'handle']);

    expect(DB::table('campaign_recipients')->count())->toBe(3);
});

it('checks suppressions right before sending', function () {
    Queue::fake([SendCampaignEmail::class]);
    $campaign = startCampaign($this->team, 2);
    app(Dispatcher::class)->tick();

    // Already in the queue when the person unsubscribes.
    $contact = within($this->team, function () {
        $contact = Contact::first();
        app(Suppressions::class)->add($contact->email, SuppressionReason::Unsubscribed);

        return $contact;
    });
    DB::table('campaign_recipients')->pluck('id')->each(fn (int $id) => app()->call([new SendCampaignEmail($this->team->id, $id), 'handle']));

    expect(statuses($campaign))->toEqualCanonicalizing(['sent' => 1, 'skipped' => 1])
        ->and(collect($this->provider->sent)->pluck('to'))->not->toContain($contact->email);
});

it('leaves out suppressed and deleted contacts', function () {
    $campaign = within($this->team, function () {
        [$a, $b] = Contact::factory()->count(3)->create();
        app(Suppressions::class)->add($a->email, SuppressionReason::Bounce);
        $campaign = draftCampaign();
        app(CampaignControl::class)->start($campaign);
        $b->delete();

        return $campaign->refresh();
    });
    expect($campaign->recipients_count)->toBe(2);

    deliver();
    expect(statuses($campaign))->toEqualCanonicalizing(['sent' => 1, 'skipped' => 1]);
});

it('marks doubtful emails and never retries them alone', function () {
    $this->provider->outcomes = [new SendResult(SendOutcome::Uncertain, error: 'timeout')];
    $campaign = startCampaign($this->team, 2);
    deliver();
    deliver();

    expect($this->provider->sent)->toHaveCount(2)
        ->and(statuses($campaign))->toEqualCanonicalizing(['uncertain' => 1, 'sent' => 1])
        ->and($campaign->refresh()->status)->toBe(CampaignStatus::Completed);

    // Only a person can decide it.
    expect(within($this->team, fn () => app(CampaignControl::class)->resolveUncertain($campaign, retry: true)))->toBe(1);
    deliver();
    expect($this->provider->sent)->toHaveCount(3)->and(statuses($campaign))->toBe(['sent' => 2]);
});

it('recovers what a dead worker left', function () {
    Queue::fake([SendCampaignEmail::class]);
    $campaign = startCampaign($this->team, 2);
    app(Dispatcher::class)->tick();
    [$first, $second] = DB::table('campaign_recipients')->orderBy('id')->pluck('id');
    DB::table('campaign_recipients')->where('id', $first)->update(['status' => 'sending', 'sending_at' => now()]);

    app(Dispatcher::class)->recover();
    expect(statuses($campaign))->toEqualCanonicalizing(['sending' => 1, 'queued' => 1]);

    $this->travel(11)->minutes();
    app(Dispatcher::class)->recover();
    // It may have been sent, so it is not repeated. The other one never left.
    expect(DB::table('campaign_recipients')->find($first)->status)->toBe('uncertain')
        ->and(DB::table('campaign_recipients')->find($second)->status)->toBe('pending');
});

it('pauses, resumes and cancels', function () {
    Queue::fake([SendCampaignEmail::class]);
    $campaign = startCampaign($this->team, 3);
    app(Dispatcher::class)->tick();
    $ids = DB::table('campaign_recipients')->orderBy('id')->pluck('id');
    $send = fn (int $id) => app()->call([new SendCampaignEmail($this->team->id, $id), 'handle']);
    $control = app(CampaignControl::class);

    within($this->team, fn () => $control->pause($campaign));
    $send($ids[0]);
    expect($this->provider->sent)->toBe([])->and(app(Dispatcher::class)->tick())->toBe(0);

    within($this->team, fn () => $control->resume($campaign));
    $send($ids[1]);
    expect($this->provider->sent)->toHaveCount(1);

    within($this->team, fn () => $control->cancel($campaign));
    $send($ids[2]);
    expect($this->provider->sent)->toHaveCount(1)
        ->and(statuses($campaign))->toEqualCanonicalizing(['sent' => 1, 'cancelled' => 2])
        ->and(within($this->team, fn () => $control->resume($campaign)))->toBeFalse();
});

it('goes back to pending and waits when the provider does not take emails', function () {
    $this->provider->outcomes = array_fill(0, 100, new SendResult(SendOutcome::NotSent, error: 'Throttling'));
    $campaign = startCampaign($this->team, 2);
    app(Dispatcher::class)->tick();

    expect(statuses($campaign))->toBe(['pending' => 2])
        ->and(count($this->provider->sent))->toBe(1)
        ->and(DailyLimit::usedToday($this->team->id))->toBe(0)
        ->and(app(Dispatcher::class)->tick())->toBe(0);

    for ($i = 0; $i < 9; $i++) {
        $this->travel(301)->seconds();
        app(Dispatcher::class)->tick();
    }
    expect($campaign->refresh()->status)->toBe(CampaignStatus::Paused)->and($campaign->problem)->toBe(CampaignProblem::ProviderFailing);
});

it('pauses when everything is rejected', function () {
    $this->provider->outcomes = array_fill(0, 100, new SendResult(SendOutcome::Rejected, error: 'smtp_550'));
    $campaign = startCampaign($this->team, 30);
    deliver();

    expect($campaign->refresh()->problem)->toBe(CampaignProblem::Rejections)
        ->and(statuses($campaign))->toEqualCanonicalizing(['failed' => 20, 'pending' => 10]);
});

it('respects the daily limit and continues the next day', function () {
    $this->team->forceFill(['daily_limit' => 2])->save();
    $campaign = startCampaign($this->team, 3);
    deliver();
    expect(statuses($campaign))->toEqualCanonicalizing(['sent' => 2, 'pending' => 1]);

    $this->travel(1)->days();
    deliver();
    expect(statuses($campaign))->toBe(['sent' => 3]);
});

it('does not send from a company that is suspended or deleted', function (Closure $change) {
    Queue::fake([SendCampaignEmail::class]);
    startCampaign($this->team, 1);
    app(Dispatcher::class)->tick();
    $change($this->team);

    app()->call([new SendCampaignEmail($this->team->id, DB::table('campaign_recipients')->value('id')), 'handle']);
    expect($this->provider->sent)->toBe([])->and(app(Dispatcher::class)->tick())->toBe(0);
})->with([
    'suspended' => fn (Team $team) => $team->forceFill(['sending_status' => SendingStatus::Suspended])->save(),
    'deleted' => fn (Team $team) => $team->delete(),
]);

it('shares a provider fairly between companies', function () {
    config(['malka.platform_provider' => 'fake']);
    Queue::fake([SendCampaignEmail::class]);
    $this->provider->rate = 2;
    $big = startCampaign($this->team, 50);
    $small = startCampaign(readyToSend(User::factory()->create()->currentTeam), 4);

    // Five seconds of work: ten emails. What the small one does not use goes to the big one.
    app(Dispatcher::class)->tick();
    app(Dispatcher::class)->tick();
    expect(statuses($small))->toBe(['queued' => 4])
        ->and(statuses($big)['queued'])->toBe(6)
        ->and(app(Dispatcher::class)->tick())->toBe(0);
});

it('limits the speed of each provider account', function () {
    $channel = app(SendingChannel::class);
    $this->freezeTime();
    $results = collect(range(1, 5))->map(fn () => $channel->waitForTurn('a', 3, 0));

    expect($results->filter())->toHaveCount(3)
        ->and($channel->waitForTurn('b', 3, 0))->toBeTrue();
});

it('starts scheduled campaigns on time and checks again', function () {
    $campaign = within($this->team, function () {
        Contact::factory()->create();
        $campaign = draftCampaign();
        app(CampaignControl::class)->schedule($campaign, now()->addHour());

        return $campaign;
    });
    deliver();
    expect($this->provider->sent)->toBe([]);

    $this->travel(61)->minutes();
    deliver();
    expect($this->provider->sent)->toHaveCount(1);

    $other = within($this->team, function () {
        $campaign = draftCampaign();
        app(CampaignControl::class)->schedule($campaign, now()->addMinute());

        return $campaign;
    });
    DB::table('sending_domains')->update(['verified_at' => null]);
    $this->travel(2)->minutes();
    deliver();
    expect($other->refresh()->status)->toBe(CampaignStatus::Draft)->and($other->problem)->toBe(CampaignProblem::NoDomain);
});

it('explains what is missing', function (Closure $break, CampaignProblem $problem) {
    within($this->team, function () use ($break, $problem) {
        Contact::factory()->create();
        $campaign = draftCampaign();
        $break($campaign, $this->team);
        expect(app(CampaignControl::class)->problem($campaign->refresh()))->toBe($problem);
    });
})->with([
    'subject' => [fn ($campaign) => $campaign->update(['subject' => '']), CampaignProblem::Incomplete],
    'address' => [fn ($campaign, $team) => $team->update(['postal_address' => null]), CampaignProblem::NoPostalAddress],
    'approval' => [fn ($campaign, $team) => $team->forceFill(['sending_status' => 'pending'])->save(), CampaignProblem::NotAllowed],
    'domain' => [fn ($campaign) => $campaign->update(['from_email' => 'a@otro.example.com']), CampaignProblem::NoDomain],
    'empty list' => [fn ($campaign) => $campaign->update(['audience_type' => 'list', 'audience_id' => ContactList::create(['name' => 'X'])->id]), CampaignProblem::NoAudience],
    'deleted list' => [fn ($campaign) => $campaign->update(['audience_type' => 'list', 'audience_id' => 999]), CampaignProblem::NoAudience],
]);

it('waits when the counters are not available', function () {
    Queue::fake([SendCampaignEmail::class]);
    $campaign = startCampaign($this->team, 1);
    app(Dispatcher::class)->tick();
    Cache::shouldReceive('has')->andThrow(new RedisException('down'));

    expect(fn () => app()->call([new SendCampaignEmail($this->team->id, DB::table('campaign_recipients')->value('id')), 'handle']))->toThrow(RedisException::class)
        ->and($this->provider->sent)->toBe([])
        ->and(within($this->team, fn () => CampaignRecipient::sole()->status))->toBe(RecipientStatus::Queued);
});

it('stops when the domain is no longer verified, and does not resume', function () {
    $campaign = startCampaign($this->team, 2);
    DB::table('sending_domains')->update(['verified_at' => null]);
    deliver();

    expect($this->provider->sent)->toBe([])
        ->and(statuses($campaign))->toBe(['pending' => 2])
        ->and($campaign->refresh()->problem)->toBe(CampaignProblem::NoDomain);

    $this->actingAs($this->team->owner())->post(route('campaigns.resume', [$this->team, $campaign]));
    expect($campaign->refresh()->status)->toBe(CampaignStatus::Paused);
});

it('gives up on an address whose server always answers later', function () {
    $campaign = startCampaign($this->team, 1);
    $this->provider->outcomes = array_fill(0, 20, new SendResult(SendOutcome::NotSent, error: 'smtp_450'));

    for ($i = 0; $i < 12; $i++) {
        deliver(1);
        $this->travel(301)->seconds();
    }

    expect($this->provider->sent)->toHaveCount(8)
        ->and(statuses($campaign))->toBe(['failed' => 1])
        ->and($campaign->refresh()->status)->toBe(CampaignStatus::Completed);
});

it('cancels an email that the provider did not take after the cancellation', function () {
    $campaign = startCampaign($this->team, 1);
    $this->provider->outcomes = [new SendResult(SendOutcome::NotSent, error: 'connection')];
    $this->provider->before = fn () => app(CampaignControl::class)->cancel($campaign);
    deliver();

    expect(statuses($campaign))->toBe(['cancelled' => 1]);
});

it('leaves a worker free when the server of a company is slow', function () {
    config(['horizon.defaults.sending.maxProcesses' => 3]);
    $channel = app(SendingChannel::class);
    $room = null;

    $channel->withRoom(1, function () use ($channel, &$room) {
        $channel->withRoom(1, function () use ($channel, &$room) {
            $room = [$channel->withRoom(1, fn () => null), $channel->withRoom(2, fn () => null)];
        });
    });

    expect($room)->toBe([false, true])->and($channel->isOnHold(1))->toBeTrue()->and($channel->isOnHold(2))->toBeFalse();
});
