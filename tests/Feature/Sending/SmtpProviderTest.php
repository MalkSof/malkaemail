<?php

use App\Enums\SendOutcome;
use App\Mail\OutgoingEmail;
use App\Mail\Providers\ProviderException;
use App\Mail\Providers\SmtpProvider;
use App\Net\HostGuard;
use Symfony\Component\Process\Process;
use Tests\Support\FakeDns;

/** Starts a real SMTP conversation on localhost. */
function smtpServer(string $mode): array
{
    $process = new Process([PHP_BINARY, base_path('tests/Support/smtp-server.php'), $mode]);
    $process->start();
    $process->waitUntil(fn ($type, $output) => str_contains($output, "\n"));

    return [$process, (int) $process->getOutput()];
}

function smtpSend(int $port): SendOutcome
{
    FakeDns::install();
    config(['malka.trusted_smtp_hosts' => ['127.0.0.1']]);

    return (new SmtpProvider(['host' => '127.0.0.1', 'port' => $port], app(HostGuard::class)))
        ->send(new OutgoingEmail('a@tienda.example', 'Tienda', 'b@example.com', 'Hola', '<p>x</p>', 'x'))
        ->outcome;
}

it('maps the server answer to an outcome', function (string $mode, SendOutcome $expected) {
    [$process, $port] = smtpServer($mode);

    try {
        expect(smtpSend($port))->toBe($expected);
    } finally {
        $process->stop(0);
    }
})->with([
    'accepted' => ['accept', SendOutcome::Accepted],
    'temporary refusal' => ['tempfail', SendOutcome::NotSent],
    'permanent refusal' => ['reject', SendOutcome::Rejected],
    'connection lost after the message' => ['drop', SendOutcome::Uncertain],
]);

it('knows nothing was sent when it cannot connect', function () {
    [$process, $port] = smtpServer('accept');
    $process->stop(0);

    expect(smtpSend($port))->toBe(SendOutcome::NotSent);
});

it('refuses servers without encryption', function () {
    FakeDns::install();
    [$process, $port] = smtpServer('accept');
    // Trusts the address but not the lack of TLS.
    $guard = Mockery::mock(HostGuard::class, ['resolve' => '127.0.0.1', 'isTrusted' => false]);

    try {
        (new SmtpProvider(['host' => 'smtp.example', 'port' => $port], $guard))->checkConnection();
    } finally {
        $process->stop(0);
    }
})->throws(ProviderException::class);
