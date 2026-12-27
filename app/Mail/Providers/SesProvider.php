<?php

namespace App\Mail\Providers;

use App\Enums\ProviderCapability;
use App\Enums\SendOutcome;
use App\Mail\Domains\DomainState;
use App\Mail\OutgoingEmail;
use App\Mail\SendResult;
use Aws\Credentials\CredentialsInterface;
use Aws\Exception\AwsException;
use Aws\Result;
use Aws\SesV2\SesV2Client;
use GuzzleHttp\Exception\ConnectException;
use Illuminate\Support\Facades\Cache;

class SesProvider implements EmailProvider, ManagesDomains
{
    /** Comes back in every event. */
    public const string REFERENCE_TAG = 'malka_recipient';

    /** Marks the identities created here: the account can have others, of other systems. */
    private const array OWN_TAG = ['Key' => 'malka-mail', 'Value' => 'domain'];

    private const array THROTTLED = ['TooManyRequestsException', 'LimitExceededException', 'ThrottlingException', 'Throttling'];

    /** They affect the whole account, so failing the recipient would be unfair. */
    private const array ACCOUNT = ['AccountSuspendedException', 'SendingPausedException', 'MailFromDomainNotVerifiedException', 'NotFoundException'];

    private const array DENIED = ['AccessDeniedException', 'UnrecognizedClientException', 'InvalidClientTokenId', 'SignatureDoesNotMatch', 'InvalidSignatureException', 'CredentialsError'];

    public function __construct(
        private SesV2Client $client,
        private string $region,
        private ?string $configurationSet = null,
        private ?SesTenant $tenant = null,
    ) {}

    public function capabilities(): array
    {
        // SES only reports what happened through a configuration set.
        return $this->configurationSet === null ? [ProviderCapability::DomainManagement] : ProviderCapability::cases();
    }

    public function checkConnection(): void
    {
        $account = $this->call('getAccount');

        if (! $account['SendingEnabled']) {
            throw new ProviderException(__('Amazon SES has paused sending on this account.'));
        }
    }

    public function maxPerSecond(): int
    {
        $key = 'ses-rate:'.hash('sha256', $this->region.$this->accessKey());

        if (($rate = Cache::get($key)) !== null) {
            return (int) $rate;
        }

        try {
            $rate = max(1, (int) floor($this->client->getAccount()['SendQuota']['MaxSendRate'] ?? 1));
            Cache::put($key, $rate, 3600);
            Cache::put("{$key}:last", $rate, 86400);
        } catch (AwsException) {
            // The last known one, or the minimum of any account. Asks again soon,
            // and does not replace what another worker found out meanwhile.
            $rate = (int) Cache::get("{$key}:last", 1);
            Cache::add($key, $rate, 10);
        }

        return $rate;
    }

    private function accessKey(): string
    {
        /** @var CredentialsInterface $credentials */
        $credentials = $this->client->getCredentials()->wait();

        return $credentials->getAccessKeyId();
    }

    public function send(OutgoingEmail $email): SendResult
    {
        try {
            $result = $this->client->sendEmail([
                'FromEmailAddress' => $email->fromEmail,
                'Destination' => ['ToAddresses' => [$email->to]],
                'Content' => ['Raw' => ['Data' => $email->toMime()->toString()]],
                ...($this->configurationSet === null ? [] : ['ConfigurationSetName' => $this->configurationSet]),
                ...($this->tenant?->name() === null ? [] : ['TenantName' => $this->tenant->name()]),
                ...($email->reference === null ? [] : ['EmailTags' => [['Name' => self::REFERENCE_TAG, 'Value' => $email->reference]]]),
            ]);

            return new SendResult(SendOutcome::Accepted, $result['MessageId']);
        } catch (AwsException $e) {
            return new SendResult($this->outcome($e), error: $e->getAwsErrorCode() ?? 'connection');
        }
    }

    public function syncDomain(string $domain, bool $trusted): DomainState
    {
        $existing = $this->findIdentity($domain);
        $identity = $existing ?? $this->createIdentity($domain);
        $mailFrom = ($identity['MailFromAttributes']['MailFromDomain'] ?? '') ?: "bounce.{$domain}";

        if ($trusted || $existing === null || $this->isOwn($existing)) {
            $this->ensureMailFrom($domain, $mailFrom, $identity);
        }

        if ($trusted) {
            try {
                $this->tenant?->attach($domain);
            } catch (AwsException $e) {
                throw $this->exception($e);
            }
        }

        $dkim = $identity['DkimAttributes'] ?? [];
        $records = [];

        // Domains that bring their own DKIM key have no tokens to publish.
        if (($dkim['SigningAttributesOrigin'] ?? 'AWS_SES') !== 'EXTERNAL') {
            $zone = $dkim['SigningHostedZone'] ?? 'dkim.amazonses.com';

            foreach ($dkim['Tokens'] ?? [] as $token) {
                $records[] = ['type' => 'CNAME', 'name' => "{$token}._domainkey.{$domain}", 'value' => "{$token}.{$zone}", 'purpose' => 'dkim'];
            }
        }

        $records[] = ['type' => 'MX', 'name' => $mailFrom, 'value' => "10 feedback-smtp.{$this->region}.amazonses.com", 'purpose' => 'spf'];
        $records[] = ['type' => 'TXT', 'name' => $mailFrom, 'value' => 'v=spf1 include:amazonses.com ~all', 'purpose' => 'spf'];

        return new DomainState($records, match ($dkim['Status'] ?? null) {
            'SUCCESS' => (bool) ($identity['VerifiedForSendingStatus'] ?? false),
            'TEMPORARY_FAILURE' => null,
            default => false,
        });
    }

    public function removeDomain(string $domain): void
    {
        try {
            $this->tenant?->detach($domain);
            $identity = $this->findIdentity($domain);

            if ($identity !== null && $this->isOwn($identity)) {
                $this->client->deleteEmailIdentity(['EmailIdentity' => $domain]);
            }
        } catch (AwsException $e) {
            if ($e->getAwsErrorCode() !== 'NotFoundException') {
                throw $this->exception($e);
            }
        }
    }

    /** @return Result<array<string, mixed>>|null */
    private function findIdentity(string $domain): ?Result
    {
        try {
            return $this->client->getEmailIdentity(['EmailIdentity' => $domain]);
        } catch (AwsException $e) {
            return $e->getAwsErrorCode() === 'NotFoundException' ? null : throw $this->exception($e);
        }
    }

    /** @return Result<array<string, mixed>> */
    private function createIdentity(string $domain): Result
    {
        return $this->call('createEmailIdentity', ['EmailIdentity' => $domain, 'Tags' => [self::OWN_TAG]]);
    }

    /** @param Result<array<string, mixed>> $identity */
    private function isOwn(Result $identity): bool
    {
        return in_array(self::OWN_TAG['Key'], array_column($identity['Tags'] ?? [], 'Key'), true);
    }

    /**
     * An existing MAIL FROM is respected: the account may be used by other systems.
     *
     * @param  Result<array<string, mixed>>  $identity
     */
    private function ensureMailFrom(string $domain, string $mailFrom, Result $identity): void
    {
        // After 72 hours without the MX record SES gives up until it is set again.
        if (! in_array($identity['MailFromAttributes']['MailFromDomainStatus'] ?? 'FAILED', ['PENDING', 'SUCCESS', 'TEMPORARY_FAILURE'], true)) {
            $this->call('putEmailIdentityMailFromAttributes', [
                'EmailIdentity' => $domain,
                'MailFromDomain' => $mailFrom,
                'BehaviorOnMxFailure' => 'USE_DEFAULT_VALUE',
            ]);
        }
    }

    /**
     * @param  array<string, mixed>  $arguments
     * @return Result<array<string, mixed>>
     */
    private function call(string $operation, array $arguments = []): Result
    {
        try {
            return $this->client->{$operation}($arguments);
        } catch (AwsException $e) {
            throw $this->exception($e);
        }
    }

    private function outcome(AwsException $e): SendOutcome
    {
        $status = $e->getStatusCode();

        return match (true) {
            in_array($e->getAwsErrorCode(), [...self::THROTTLED, ...self::DENIED, ...self::ACCOUNT], true) => SendOutcome::NotSent,
            $status !== null && $status >= 400 && $status < 500 => SendOutcome::Rejected,
            // The connection was never established, so nothing was transmitted.
            $status === null && $e->getPrevious() instanceof ConnectException => SendOutcome::NotSent,
            default => SendOutcome::Uncertain,
        };
    }

    private function exception(AwsException $e): ProviderException
    {
        return new ProviderException(match (true) {
            in_array($e->getAwsErrorCode(), self::DENIED, true) => __('Amazon SES rejected the credentials or they lack permissions.'),
            in_array($e->getAwsErrorCode(), self::THROTTLED, true) => __('Amazon SES is limiting requests. Try again in a minute.'),
            default => __('Amazon SES did not accept the request. Check the data and try again.'),
        }, previous: $e);
    }
}
