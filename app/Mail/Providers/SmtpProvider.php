<?php

namespace App\Mail\Providers;

use App\Enums\SendOutcome;
use App\Mail\OutgoingEmail;
use App\Mail\SendResult;
use App\Net\HostGuard;
use App\Net\UnsafeHost;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;
use Symfony\Component\Mailer\Transport\Smtp\EsmtpTransport;
use Symfony\Component\Mailer\Transport\Smtp\Stream\SocketStream;

class SmtpProvider implements EmailProvider
{
    /** @param array{host: string, port: int, username?: string|null, password?: string|null} $settings */
    public function __construct(private array $settings, private HostGuard $guard) {}

    /** Generic SMTP reports nothing after accepting the message. */
    public function capabilities(): array
    {
        return [];
    }

    public function maxPerSecond(): int
    {
        return config()->integer('malka.smtp_rate');
    }

    public function checkConnection(): void
    {
        try {
            $transport = $this->transport();
            $transport->start();
            $transport->stop();
        } catch (UnsafeHost $e) {
            throw new ProviderException(__('That server cannot be used. It must have a public address.'), previous: $e);
        } catch (TransportExceptionInterface $e) {
            // The server's own words stay out: they would help to probe other hosts.
            throw new ProviderException(__('Could not connect to the SMTP server. Check the host, port, username and password.'), previous: $e);
        }
    }

    public function send(OutgoingEmail $email): SendResult
    {
        try {
            $transport = $this->transport();
            $transport->start();
        } catch (UnsafeHost|TransportExceptionInterface) {
            return new SendResult(SendOutcome::NotSent, error: 'connection');
        }

        try {
            return new SendResult(SendOutcome::Accepted, $transport->send($email->toMime())?->getMessageId());
        } catch (TransportExceptionInterface $e) {
            // Only an explicit answer from the server proves it was not accepted.
            $outcome = match (intdiv($e->getCode(), 100)) {
                4 => SendOutcome::NotSent,
                5 => SendOutcome::Rejected,
                default => SendOutcome::Uncertain,
            };

            return new SendResult($outcome, error: $e->getCode() > 0 ? "smtp_{$e->getCode()}" : 'connection');
        }
    }

    /** @throws UnsafeHost */
    private function transport(): EsmtpTransport
    {
        ['host' => $host, 'port' => $port] = $this->settings;
        $address = $this->guard->resolve($host);

        $transport = new EsmtpTransport(str_contains($address, ':') ? "[{$address}]" : $address, $port, $port === 465);
        // Without TLS the password would travel in clear text.
        $transport->setRequireTls(! $this->guard->isTrusted($host));
        $transport->setLocalDomain((string) parse_url((string) config('app.url'), PHP_URL_HOST) ?: 'localhost');

        if ($username = $this->settings['username'] ?? null) {
            $transport->setUsername($username)->setPassword($this->settings['password'] ?? '');
        }

        /** @var SocketStream $stream */
        $stream = $transport->getStream();
        $stream->setTimeout(10);
        // We connect to an IP, so the certificate is checked against the name.
        $stream->setStreamOptions(['ssl' => ['peer_name' => $host]]);

        return $transport;
    }
}
