<?php

use App\Enums\SendOutcome;
use App\Mail\OutgoingEmail;
use App\Mail\Providers\ProviderException;
use App\Mail\Providers\SesClientFactory;
use App\Mail\Providers\SesProvider;
use Aws\Exception\AwsException;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Promise\Create;
use GuzzleHttp\Psr7\Request;
use Tests\Support\FakeSes;

function ses(FakeSes $fake): SesProvider
{
    return new SesProvider($fake->make('us-east-1', null), 'us-east-1');
}

function email(): OutgoingEmail
{
    return new OutgoingEmail('hola@tienda.example', 'Tienda Ñandú', 'ana@example.com', 'Ofertas ñ', '<p>Hola</p>', 'Hola', ['List-Unsubscribe' => '<https://example.com/u>']);
}

const IDENTITY = [
    'VerifiedForSendingStatus' => true,
    'DkimAttributes' => ['Status' => 'SUCCESS', 'Tokens' => ['aaa', 'bbb', 'ccc'], 'SigningHostedZone' => 'dkim.us-east-1.example', 'SigningAttributesOrigin' => 'AWS_SES'],
    'MailFromAttributes' => ['MailFromDomain' => 'bounce.tienda.example', 'MailFromDomainStatus' => 'SUCCESS', 'BehaviorOnMxFailure' => 'USE_DEFAULT_VALUE'],
];

it('never lets the SDK retry', function () {
    $client = (new SesClientFactory)->make('us-east-1', ['key' => 'k', 'secret' => 's']);
    $calls = 0;
    $client->getHandlerList()->setHandler(function ($command) use (&$calls) {
        $calls++;

        return Create::rejectionFor(new AwsException('down', $command, ['connection_error' => true]));
    });

    $result = (new SesProvider($client, 'us-east-1'))->send(email());

    expect($calls)->toBe(1)->and($result->outcome)->toBe(SendOutcome::Uncertain);
});

it('sends our own MIME', function () {
    $fake = FakeSes::install()->answer(['MessageId' => 'abc']);
    $result = ses($fake)->send(email());
    $raw = $fake->commands[0]['Content']['Raw']['Data'];

    expect($result->outcome)->toBe(SendOutcome::Accepted)
        ->and($result->messageId)->toBe('abc')
        ->and($raw)->toContain('List-Unsubscribe: <https://example.com/u>')->toContain('multipart/alternative');
});

it('tells apart what can be retried', function (?string $code, ?int $status, array $context, SendOutcome $expected) {
    expect(ses(FakeSes::install()->fail($code, $status, $context))->send(email())->outcome)->toBe($expected);
})->with([
    'throttled' => ['TooManyRequestsException', 429, [], SendOutcome::NotSent],
    'refused' => ['MessageRejected', 400, [], SendOutcome::Rejected],
    'server error' => ['InternalFailure', 500, [], SendOutcome::Uncertain],
    'cannot connect' => [null, null, ['connection_error' => true, 'exception' => new ConnectException('x', new Request('POST', '/'))], SendOutcome::NotSent],
    'timeout' => [null, null, ['connection_error' => true], SendOutcome::Uncertain],
]);

it('creates the identity once and returns its DNS records', function () {
    $fake = FakeSes::install()->fail('NotFoundException', 404)
        ->answer(['VerifiedForSendingStatus' => false, 'DkimAttributes' => ['Status' => 'PENDING'] + IDENTITY['DkimAttributes']])
        ->answer();
    $state = ses($fake)->syncDomain('tienda.example', trusted: true);

    expect($fake->operations())->toBe(['GetEmailIdentity', 'CreateEmailIdentity', 'PutEmailIdentityMailFromAttributes'])
        ->and($state->verified)->toBeFalse()
        ->and($state->records)->toHaveCount(5)
        ->and($state->records[0])->toMatchArray(['type' => 'CNAME', 'name' => 'aaa._domainkey.tienda.example', 'value' => 'aaa.dkim.us-east-1.example'])
        ->and($state->records[3])->toMatchArray(['type' => 'MX', 'name' => 'bounce.tienda.example', 'value' => '10 feedback-smtp.us-east-1.amazonses.com']);
});

it('does not change an identity that is already set up', function () {
    $fake = FakeSes::install()->answer(IDENTITY);

    expect(ses($fake)->syncDomain('tienda.example', trusted: true)->verified)->toBeTrue()
        ->and($fake->operations())->toBe(['GetEmailIdentity']);
});

it('reports an unknown state as unknown', function () {
    $identity = IDENTITY;
    $identity['DkimAttributes']['Status'] = 'TEMPORARY_FAILURE';

    expect(ses(FakeSes::install()->answer($identity))->syncDomain('tienda.example', trusted: true)->verified)->toBeNull();
});

it('explains credential problems without technical details', function () {
    ses(FakeSes::install()->fail('UnrecognizedClientException', 403))->checkConnection();
})->throws(ProviderException::class, 'Amazon SES rejected the credentials or they lack permissions.');

it('does not touch an identity of another system without proof of ownership', function () {
    $fake = FakeSes::install()->answer(['DkimAttributes' => ['Status' => 'SUCCESS']])->answer(['DkimAttributes' => ['Status' => 'SUCCESS']]);
    ses($fake)->syncDomain('operator.example', trusted: false);
    ses($fake)->removeDomain('operator.example');

    expect($fake->operations())->toBe(['GetEmailIdentity', 'GetEmailIdentity']);
});

it('remembers the last known speed when Amazon does not answer', function () {
    $fake = FakeSes::install()->answer(['SendQuota' => ['MaxSendRate' => 14.0]])->fail('TooManyRequestsException', 429)->answer(['SendQuota' => ['MaxSendRate' => 20.0]]);
    $ses = ses($fake);

    expect($ses->maxPerSecond())->toBe(14)->and($ses->maxPerSecond())->toBe(14);
    $this->travel(61)->minutes();
    expect($ses->maxPerSecond())->toBe(14);
    $this->travel(11)->seconds();
    expect($ses->maxPerSecond())->toBe(20);
});
