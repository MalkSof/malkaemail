<?php

use App\Campaigns\CampaignControl;
use App\Campaigns\CampaignReport;
use App\Campaigns\Dispatcher;
use App\Enums\ProviderType;
use App\Mail\Events\SesEventHandler;
use App\Mail\Events\SesEventSetup;
use App\Mail\Providers\SesClientFactory;
use App\Models\CampaignRecipient;
use App\Models\Contact;
use App\Models\ProviderConnection;
use App\Models\Suppression;
use App\Models\User;
use App\Tracking\TrackingLinks;
use Aws\MockHandler;
use Aws\Result;
use Aws\Sns\Message;
use Aws\Sns\MessageValidator;
use Aws\Sns\SnsClient;
use Aws\Sqs\SqsClient;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Sleep;
use Tests\Support\FakeSes;

beforeEach(function () {
    Sleep::fake();
    $this->provider = fakeProvider();
    $this->team = readyToSend(User::factory()->create()->currentTeam);
    $this->campaign = within($this->team, function () {
        Contact::factory()->create(['email' => 'ana@example.com']);
        $campaign = draftCampaign();
        app(CampaignControl::class)->start($campaign);
        app(Dispatcher::class)->tick();

        return $campaign->refresh();
    });
    $this->recipient = within($this->team, fn () => CampaignRecipient::sole());
    $this->links = app(TrackingLinks::class);
});

function counts(): array
{
    return within(test()->team, fn () => app(CampaignReport::class)->counts([test()->campaign->id])[test()->campaign->id]);
}

/** @param array<string, mixed> $details */
function sesEvent(string $type, array $details = [], ?int $recipient = null, string $time = '2026-12-25T10:00:00.000Z'): string
{
    return json_encode([
        'eventType' => $type,
        strtolower($type) => ['timestamp' => $time, ...$details],
        'mail' => ['timestamp' => '2026-12-25T09:59:00.000Z', 'messageId' => 'ses-1', 'tags' => ['malka_recipient' => [(string) ($recipient ?? test()->recipient->id)]]],
    ]);
}

function handleEvent(string $json, ?int $teamId = null): void
{
    app(SesEventHandler::class)->handle($json, $teamId);
}

it('records the first open and click, and redirects to the original address', function () {
    preg_match('/http[^"]+\/t\/c\/[^"]+/', $this->provider->sent[0]->html, $click);
    preg_match('/http[^"]+\/t\/o\/[^"]+/', $this->provider->sent[0]->html, $open);

    $this->get($open[0])->assertOk()->assertHeader('Content-Type', 'image/gif');
    $this->get($open[0]);
    $response = $this->get($click[0])->assertRedirect('https://tienda.example.com/oferta?a=1&b=2');
    $this->get($click[0]);

    expect($response->headers->getCookies())->toBe([])
        ->and(counts())->toMatchArray(['opened' => 1, 'clicked' => 1])
        ->and(DB::table('email_events')->count())->toBe(2)
        ->and(within($this->team, fn () => app(CampaignReport::class)->links($this->campaign)))->toBe([['url' => 'https://tienda.example.com/oferta?a=1&b=2', 'clicks' => 1]]);
});

it('counts a click as an open', function () {
    $link = DB::table('campaign_links')->value('id');
    $this->get($this->links->click($this->recipient->id, $link))->assertRedirect();

    expect(counts())->toMatchArray(['opened' => 1, 'clicked' => 1]);
});

it('rejects links that were not signed by us', function () {
    $link = DB::table('campaign_links')->value('id');
    $click = basename($this->links->click($this->recipient->id, $link));

    $this->get('/t/c/'.substr($click, 0, -1).(str_ends_with($click, 'a') ? 'b' : 'a'))->assertNotFound();
    // A link of one type is not valid for another.
    $this->get("/u/{$click}")->assertNotFound();
    $this->get('/t/c/'.basename($this->links->unsubscribe($this->recipient->id)))->assertNotFound();
    // Nor the link of another campaign.
    $other = DB::table('campaign_links')->insertGetId(['team_id' => $this->team->id, 'campaign_id' => within($this->team, fn () => draftCampaign())->id, 'url' => 'https://x.example.com']);
    $this->get($this->links->click($this->recipient->id, $other))->assertNotFound();
    expect(counts()['clicked'])->toBe(0);
});

it('keeps old links working when the key changes', function () {
    $url = $this->links->unsubscribe($this->recipient->id);
    config(['app.previous_keys' => [config('app.key')], 'app.key' => 'base64:'.base64_encode(random_bytes(32))]);
    $this->get($url)->assertOk();

    config(['app.previous_keys' => []]);
    $this->get($url)->assertNotFound();
});

it('only unsubscribes with a POST', function () {
    $url = $this->links->unsubscribe($this->recipient->id);

    $this->get($url)->assertOk()->assertSee($this->team->name);
    expect(within($this->team, fn () => Suppression::count()))->toBe(0);

    // As Gmail does it: without session or token.
    $this->post($url, ['List-Unsubscribe' => 'One-Click'])->assertOk()->assertSee('Listo');
    $this->post($url)->assertOk();

    within($this->team, function () {
        expect(Suppression::sole()->reason->value)->toBe('unsubscribed')
            ->and(Contact::mailable()->count())->toBe(0)
            ->and(DB::table('consents')->where('type', 'withdrawn')->count())->toBe(1);
    });
    expect(counts()['unsubscribed'])->toBe(1)->and(DB::table('email_events')->count())->toBe(1);
});

it('unsubscribes even when the contact was deleted', function () {
    within($this->team, fn () => Contact::sole()->delete());
    $this->post($this->links->unsubscribe($this->recipient->id))->assertOk();

    expect(within($this->team, fn () => Suppression::sole())->email)->toBeNull();
});

it('ignores repeated events and accepts them in any order', function () {
    $bounce = sesEvent('Bounce', ['bounceType' => 'Permanent', 'feedbackId' => 'f1']);
    foreach ([$bounce, sesEvent('Delivery', time: '2026-12-25T09:59:30.000Z'), $bounce, $bounce] as $event) {
        handleEvent($event);
    }

    expect(counts())->toMatchArray(['delivered' => 1, 'bounced' => 1])
        ->and(DB::table('email_events')->count())->toBe(2)
        ->and(within($this->team, fn () => Suppression::sole()->reason->value))->toBe('bounce');
});

it('suppresses complaints but not temporary bounces', function () {
    handleEvent(sesEvent('Bounce', ['bounceType' => 'Transient']));
    handleEvent(sesEvent('Complaint', ['complaintFeedbackType' => 'not-spam']));
    expect(within($this->team, fn () => Suppression::count()))->toBe(0);

    handleEvent(sesEvent('Complaint', ['complaintFeedbackType' => 'abuse']));
    expect(within($this->team, fn () => Suppression::sole()->reason->value))->toBe('complaint');
});

it('resolves an uncertain email when an event proves it was sent', function () {
    DB::table('campaign_recipients')->update(['status' => 'uncertain', 'sending_at' => now(), 'sent_at' => null]);
    handleEvent(sesEvent('Delivery'));

    expect(DB::table('campaign_recipients')->sole())->status->toBe('sent')->provider_message_id->toBe('ses-1');
});

it('does not let an AWS account report on the emails of another company', function () {
    $other = User::factory()->create()->currentTeam;
    handleEvent(sesEvent('Complaint'), $other->id);
    handleEvent(sesEvent('Complaint', recipient: 999999));
    handleEvent('{"eventType":"Bounce"}');
    handleEvent('not json');

    expect(counts()['complained'])->toBe(0);
});

it('accepts signed messages of the expected topic only', function () {
    $key = openssl_pkey_new(['private_key_bits' => 2048, 'config' => base_path('tests/Support/openssl.cnf')]);
    $certificate = openssl_csr_sign(openssl_csr_new(['commonName' => 'sns.amazonaws.com'], $key, ['config' => base_path('tests/Support/openssl.cnf')]), null, $key, 1, ['config' => base_path('tests/Support/openssl.cnf')]);
    openssl_x509_export($certificate, $pem);
    Http::fake(['sns.us-east-1.amazonaws.com/*.pem' => Http::response($pem), 'sns.us-east-1.amazonaws.com/?Action*' => Http::response('ok')]);
    Http::preventStrayRequests();

    $connection = within($this->team, function () {
        $connection = ProviderConnection::create(['type' => ProviderType::Ses, 'settings' => ['region' => 'us-east-1', 'key' => 'a', 'secret' => 'b']]);
        $connection->forceFill(['topic_arn' => 'arn:aws:sns:us-east-1:111122223333:malka'])->save();

        return $connection;
    });

    $send = function (array $message, bool $sign = true) use ($connection, $key) {
        $message = ['MessageId' => 'm', 'Timestamp' => '2026-12-25T10:00:00.000Z', 'TopicArn' => 'arn:aws:sns:us-east-1:111122223333:malka', 'SignatureVersion' => '2', 'SigningCertURL' => 'https://sns.us-east-1.amazonaws.com/a.pem', 'Signature' => 'eA==', ...$message];
        if ($sign) {
            openssl_sign((new MessageValidator)->getStringToSign(new Message($message)), $signature, $key, OPENSSL_ALGO_SHA256);
            $message['Signature'] = base64_encode($signature);
        }

        return $this->call('POST', route('webhooks.ses', $connection->webhook_token), content: json_encode($message));
    };

    $complaint = ['Type' => 'Notification', 'Message' => sesEvent('Complaint')];
    $send($complaint, sign: false)->assertForbidden();
    $send([...$complaint, 'TopicArn' => 'arn:aws:sns:us-east-1:999999999999:other'])->assertForbidden();
    $send([...$complaint, 'SigningCertURL' => 'https://evil.example.com/a.pem'])->assertForbidden();
    $send(['Type' => 'SubscriptionConfirmation', 'Message' => 'x', 'Token' => 't', 'SubscribeURL' => 'https://169.254.169.254/?Action'])->assertForbidden();
    expect(counts()['complained'])->toBe(0)->and($connection->refresh()->events_confirmed_at)->toBeNull();

    $send(['Type' => 'SubscriptionConfirmation', 'Message' => 'x', 'Token' => 't', 'SubscribeURL' => 'https://sns.us-east-1.amazonaws.com/?Action=Confirm'])->assertOk();
    $send($complaint)->assertOk();
    expect(counts()['complained'])->toBe(1)->and($connection->refresh()->events_confirmed_at)->not->toBeNull();

    $this->call('POST', route('webhooks.ses', str_repeat('a', 40)), content: '{}')->assertNotFound();
    $this->call('POST', route('webhooks.ses', 'platform'), content: '{}')->assertNotFound();
});

it('reads events from a queue and keeps what it could not save', function () {
    config(['malka.ses_queue_url' => 'https://sqs.us-east-1.amazonaws.com/1/q']);
    $calls = [];
    $mock = new MockHandler;
    $mock->append(new Result(['Messages' => [
        ['Body' => json_encode(['TopicArn' => 'x', 'Message' => sesEvent('Delivery')]), 'ReceiptHandle' => 'good'],
        ['Body' => sesEvent('Bounce', ['bounceType' => 'Permanent']), 'ReceiptHandle' => 'raw'],
    ]]), function ($command) use (&$calls) {
        $calls[] = $command['ReceiptHandle'];

        return new Result;
    }, function ($command) use (&$calls) {
        $calls[] = $command['ReceiptHandle'];

        return new Result;
    });
    app()->bind(SqsClient::class, fn () => new SqsClient(['region' => 'us-east-1', 'version' => 'latest', 'credentials' => ['key' => 'a', 'secret' => 'b'], 'handler' => $mock]));

    $this->artisan('malka:consume-events', ['--seconds' => 0])->assertSuccessful();
    expect($calls)->toBe(['good', 'raw'])->and(counts())->toMatchArray(['delivered' => 1, 'bounced' => 1]);
});

it('keeps events in monthly partitions and drops the old ones', function () {
    DB::statement("CREATE TABLE email_events_2020_01 PARTITION OF email_events FOR VALUES FROM ('2020-01-01') TO ('2020-02-01')");
    $this->artisan('malka:maintenance')->assertSuccessful();
    $this->artisan('malka:maintenance')->assertSuccessful();

    expect(Schema::hasTable('email_events_2020_01'))->toBeFalse()
        ->and(Schema::hasTable('email_events_'.now()->addMonth()->format('Y_m')))->toBeTrue();
});

it('prepares the AWS account of a company to report events', function () {
    config(['app.url' => 'https://mail.example.com']);
    $ses = FakeSes::install()->answer()->fail('AlreadyExistsException');
    $calls = [];
    $answer = function ($command) use (&$calls) {
        $calls[] = $command;

        return new Result(['TopicArn' => 'arn:aws:sns:us-east-1:111122223333:malka']);
    };
    $sns = new SnsClient(['region' => 'us-east-1', 'version' => 'latest', 'credentials' => ['key' => 'a', 'secret' => 'b'], 'handler' => new MockHandler([$answer, $answer, $answer])]);
    app()->instance(SesEventSetup::class, new class($ses, $sns) extends SesEventSetup
    {
        public function __construct(FakeSes $ses, private SnsClient $client)
        {
            parent::__construct($ses);
        }

        protected function sns(string $region, array $credentials): SnsClient
        {
            return $this->client;
        }
    });

    $connection = within($this->team, fn () => ProviderConnection::create(['type' => ProviderType::Ses, 'settings' => ['region' => 'us-east-1', 'key' => 'a', 'secret' => 'b']]));
    $this->actingAs(User::firstOrFail())->post(route('teams.provider.events', $this->team))->assertSessionHasNoErrors();
    $connection->refresh();

    $policy = json_decode($calls[1]['AttributeValue'], true)['Statement'][0];
    expect(array_map(fn ($command) => $command->getName(), $calls))->toBe(['CreateTopic', 'SetTopicAttributes', 'Subscribe'])
        ->and($policy['Condition']['StringEquals']['AWS:SourceArn'])->toBe("arn:aws:ses:us-east-1:111122223333:configuration-set/{$connection->configuration_set}")
        ->and($calls[2]['Endpoint'])->toBe("https://mail.example.com/webhooks/ses/{$connection->webhook_token}")
        ->and($ses->commands[1]['EventDestination']['MatchingEventTypes'])->toBe(['DELIVERY', 'BOUNCE', 'COMPLAINT', 'REJECT'])
        ->and($connection->topic_arn)->toBe('arn:aws:sns:us-east-1:111122223333:malka');

    config(['app.url' => 'http://localhost']);
    $this->post(route('teams.provider.events', $this->team))->assertSessionHasErrors();
});

it('creates the real AWS clients', function () {
    config(['malka.ses_queue_url' => 'https://sqs.sa-east-1.amazonaws.com/111122223333/events', 'malka.ses_role_arn' => 'arn:aws:iam::444455556666:role/malka-ses']);

    expect(app(SqsClient::class)->getRegion())->toBe('sa-east-1')
        ->and(app(SesClientFactory::class)->make('us-east-1', null)->getRegion())->toBe('us-east-1');
});

it('does not send again when the proof arrives after asking for a retry', function (string $status) {
    DB::table('campaign_recipients')->update(['status' => $status, 'sending_at' => now(), 'sent_at' => null]);
    handleEvent(sesEvent('Delivery'));

    expect(DB::table('campaign_recipients')->sole()->status)->toBe('sent');
})->with(['pending', 'queued']);

it('keeps a permanent bounce when a temporary one arrives later', function () {
    handleEvent(sesEvent('Bounce', ['bounceType' => 'Permanent', 'feedbackId' => 'f1']));
    handleEvent(sesEvent('Bounce', ['bounceType' => 'Transient', 'feedbackId' => 'f2']));

    expect(DB::table('campaign_recipients')->sole()->bounce_type)->toBe('permanent');
});
