<?php

namespace App\Mail\Providers;

use Aws\Credentials\AssumeRoleCredentialProvider;
use Aws\Credentials\CredentialProvider;
use Aws\SesV2\SesV2Client;
use Aws\Sts\StsClient;

class SesClientFactory
{
    /** @var callable|null Kept while the worker lives, so the role is not requested for every email. */
    private $role = null;

    /** @param array{key: string, secret: string}|null $credentials null uses the server's own AWS identity */
    public function make(string $region, ?array $credentials): SesV2Client
    {
        return new SesV2Client([
            'region' => $region,
            'version' => 'latest',
            // SES has no idempotency key: an automatic retry could send twice.
            'retries' => 0,
            'http' => ['connect_timeout' => 5, 'timeout' => 15],
            ...array_filter(['credentials' => $credentials ?? $this->platformRole($region)]),
        ]);
    }

    /** SES can live in an AWS account apart from the server. */
    private function platformRole(string $region): ?callable
    {
        $role = config('malka.ses_role_arn');

        return $role === null ? null : $this->role ??= CredentialProvider::memoize(new AssumeRoleCredentialProvider([
            'client' => new StsClient(['region' => $region, 'version' => 'latest']),
            'assume_role_params' => ['RoleArn' => $role, 'RoleSessionName' => 'malka-mail'],
        ]));
    }
}
