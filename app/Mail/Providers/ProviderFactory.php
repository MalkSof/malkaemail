<?php

namespace App\Mail\Providers;

use App\Enums\ProviderType;
use App\Models\ProviderConnection;
use App\Models\Team;
use App\Net\HostGuard;
use App\Tenancy\TeamContext;
use LogicException;

class ProviderFactory
{
    public function __construct(private SesClientFactory $ses, private HostGuard $guard, private TeamContext $context) {}

    /** Whether each company connects its own provider. */
    public function teamsBringTheirOwn(): bool
    {
        return config('malka.platform_provider') === null;
    }

    /** The provider of the active team, or null when it has not connected one. */
    public function current(): ?EmailProvider
    {
        if (! $this->teamsBringTheirOwn()) {
            return $this->platform();
        }

        $connection = ProviderConnection::first();

        return $connection === null ? null : $this->make($connection->type, $connection->settings, $connection->configuration_set);
    }

    /** @param array<string, mixed> $settings */
    public function make(ProviderType $type, array $settings, ?string $configurationSet = null): EmailProvider
    {
        return match ($type) {
            ProviderType::Ses => new SesProvider(
                $this->ses->make($settings['region'], ['key' => $settings['key'], 'secret' => $settings['secret']]),
                $settings['region'],
                $configurationSet,
            ),
            ProviderType::Smtp => new SmtpProvider([
                'host' => $settings['host'],
                'port' => (int) $settings['port'],
                'username' => $settings['username'] ?? null,
                'password' => $settings['password'] ?? null,
            ], $this->guard),
            ProviderType::Fake => $this->fake(),
        };
    }

    /** The part of the platform account of the active team, when tenants are in use. */
    public function tenant(): ?SesTenant
    {
        $account = config('malka.ses_account_id');

        if ($account === null || config('malka.platform_provider') !== ProviderType::Ses->value) {
            return null;
        }

        $region = config()->string('malka.ses_region');

        return new SesTenant($this->ses->make($region, null), Team::withTrashed()->findOrFail($this->context->id()), $region, $account, config('malka.ses_configuration_set'));
    }

    private function platform(): EmailProvider
    {
        $region = (string) config('malka.ses_region');

        return match (ProviderType::from((string) config('malka.platform_provider'))) {
            ProviderType::Ses => new SesProvider($this->ses->make($region, null), $region, config('malka.ses_configuration_set'), $this->tenant()),
            ProviderType::Fake => $this->fake(),
            ProviderType::Smtp => throw new LogicException('The platform provider must be ses or fake.'),
        };
    }

    private function fake(): FakeProvider
    {
        if (app()->isProduction()) {
            throw new LogicException('FakeProvider cannot be used in production.');
        }

        return new FakeProvider;
    }
}
