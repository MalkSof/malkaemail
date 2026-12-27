<?php

namespace App\Mail\Providers;

use App\Enums\ProviderCapability;
use App\Enums\SendOutcome;
use App\Mail\Domains\DomainState;
use App\Mail\OutgoingEmail;
use App\Mail\SendResult;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/** For development and tests: accepts everything and sends nothing. */
class FakeProvider implements EmailProvider, ManagesDomains
{
    public function capabilities(): array
    {
        return ProviderCapability::cases();
    }

    public function maxPerSecond(): int
    {
        return config()->integer('malka.fake_rate');
    }

    public function checkConnection(): void {}

    public function send(OutgoingEmail $email): SendResult
    {
        $id = 'fake-'.Str::uuid();

        // Independent record of what was accepted, to compare with the database.
        if ($ledger = config('malka.fake_ledger')) {
            usleep(random_int(5_000, 40_000));
            file_put_contents($ledger, "{$email->reference}\n", FILE_APPEND | LOCK_EX);
            usleep(random_int(0, 10_000));
        } else {
            Log::info('FakeProvider accepted a message', ['id' => $id]);
        }

        return new SendResult(SendOutcome::Accepted, $id);
    }

    public function syncDomain(string $domain, bool $trusted): DomainState
    {
        return new DomainState([
            ['type' => 'CNAME', 'name' => "fake._domainkey.{$domain}", 'value' => 'fake.dkim.example.com', 'purpose' => 'dkim'],
        ], true);
    }

    public function removeDomain(string $domain): void {}
}
