<?php

namespace App\Mail\Providers;

use App\Enums\SendingStatus;
use App\Models\Team;
use Aws\Exception\AwsException;
use Aws\SesV2\SesV2Client;

/**
 * The part of the platform account that belongs to one company. Amazon keeps
 * a separate reputation for it and can pause it without touching the others.
 *
 * https://docs.aws.amazon.com/ses/latest/dg/tenants.html
 */
class SesTenant
{
    public function __construct(
        private SesV2Client $client,
        private Team $team,
        private string $region,
        private string $accountId,
        private ?string $configurationSet,
    ) {}

    /** Null until it exists: Amazon refuses the emails of an unknown tenant. */
    public function name(): ?string
    {
        return $this->team->ses_tenant_arn === null ? null : "malka-{$this->team->id}";
    }

    /**
     * Creates the tenant if it is missing and gives it the domain.
     *
     * @throws AwsException
     */
    public function attach(string $domain): void
    {
        $name = "malka-{$this->team->id}";
        $arn = $this->unless('AlreadyExistsException', fn () => $this->client->createTenant(['TenantName' => $name])['TenantArn'])
            ?? $this->client->getTenant(['TenantName' => $name])['Tenant']['TenantArn'];

        foreach (["identity/{$domain}", ...($this->configurationSet === null ? [] : ["configuration-set/{$this->configurationSet}"])] as $resource) {
            $this->unless('AlreadyExistsException', fn () => $this->client->createTenantResourceAssociation(['TenantName' => $name, 'ResourceArn' => $this->arn($resource)]));
        }

        // Only now it can send.
        if ($this->team->ses_tenant_arn !== $arn) {
            $this->team->forceFill(['ses_tenant_arn' => $arn])->save();
            $this->sync();
        }
    }

    /** An associated domain cannot be deleted. */
    public function detach(string $domain): void
    {
        if ($this->name() !== null) {
            $this->unless('NotFoundException', fn () => $this->client->deleteTenantResourceAssociation(['TenantName' => $this->name(), 'ResourceArn' => $this->arn("identity/{$domain}")]));
        }
    }

    /** A second lock: a suspended company cannot send even if we fail. */
    public function sync(): void
    {
        if ($this->team->ses_tenant_arn !== null) {
            $this->client->updateReputationEntityCustomerManagedStatus([
                'ReputationEntityType' => 'RESOURCE',
                'ReputationEntityReference' => $this->team->ses_tenant_arn,
                'SendingStatus' => $this->team->sending_status === SendingStatus::Suspended ? 'DISABLED' : 'ENABLED',
            ]);
        }
    }

    private function arn(string $resource): string
    {
        return "arn:aws:ses:{$this->region}:{$this->accountId}:{$resource}";
    }

    /**
     * @template T
     *
     * @param  callable(): T  $call
     * @return T|null
     */
    private function unless(string $error, callable $call): mixed
    {
        try {
            return $call();
        } catch (AwsException $e) {
            return $e->getAwsErrorCode() === $error ? null : throw $e;
        }
    }
}
