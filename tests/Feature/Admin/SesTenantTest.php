<?php

use App\Admin\CompanyControl;
use App\Mail\OutgoingEmail;
use App\Mail\Providers\ProviderFactory;
use App\Models\User;
use Illuminate\Support\Facades\Notification;
use Tests\Support\FakeSes;

const TENANT = 'arn:aws:ses:us-east-1:111122223333:tenant/x';

beforeEach(function () {
    Notification::fake();
    config(['malka.platform_provider' => 'ses', 'malka.ses_account_id' => '111122223333', 'malka.ses_configuration_set' => 'malka']);
    $this->ses = FakeSes::install();
    $this->team = User::factory()->create()->currentTeam;
    $this->names = fn () => array_map(fn ($command) => $command->getName(), $this->ses->commands);
    $this->email = new OutgoingEmail('a@tienda.example', 'T', 'ana@example.com', 'S', '<p>x</p>', 'x', []);
});

it('gives each company its own tenant when it adds a domain', function () {
    $identity = ['DkimAttributes' => ['Status' => 'PENDING'], 'MailFromAttributes' => ['MailFromDomain' => 'b.tienda.example', 'MailFromDomainStatus' => 'SUCCESS']];
    $this->ses->answer(['MessageId' => '0'])->answer($identity)->answer(['TenantArn' => TENANT])->answer([])->answer([])->answer([])->answer(['MessageId' => '1']);

    within($this->team, function () {
        // Before the tenant exists the email goes without it.
        app(ProviderFactory::class)->current()->send($this->email);
        app(ProviderFactory::class)->current()->syncDomain('tienda.example', trusted: true);
        app(ProviderFactory::class)->current()->send($this->email);
    });

    $commands = $this->ses->commands;
    expect(($this->names)())->toBe(['SendEmail', 'GetEmailIdentity', 'CreateTenant', 'CreateTenantResourceAssociation', 'CreateTenantResourceAssociation', 'UpdateReputationEntityCustomerManagedStatus', 'SendEmail'])
        ->and($commands[0]['TenantName'])->toBeNull()
        ->and($commands[3]['ResourceArn'])->toBe('arn:aws:ses:us-east-1:111122223333:identity/tienda.example')
        ->and($commands[4]['ResourceArn'])->toBe('arn:aws:ses:us-east-1:111122223333:configuration-set/malka')
        ->and($commands[6]['TenantName'])->toBe("malka-{$this->team->id}")
        ->and($this->team->refresh()->ses_tenant_arn)->toBe(TENANT);
});

it('separates the domain from the tenant before deleting it', function () {
    $this->team->forceFill(['ses_tenant_arn' => TENANT])->save();
    $this->ses->answer([])->answer(['Tags' => [['Key' => 'malka-mail', 'Value' => 'domain']]])->answer([]);
    within($this->team, fn () => app(ProviderFactory::class)->current()->removeDomain('tienda.example'));

    expect(($this->names)())->toBe(['DeleteTenantResourceAssociation', 'GetEmailIdentity', 'DeleteEmailIdentity']);
});

it('also blocks a suspended company in Amazon', function () {
    $this->team->forceFill(['ses_tenant_arn' => TENANT])->save();
    $this->ses->answer([])->answer([]);
    app(CompanyControl::class)->suspend($this->team, 'x');
    app(CompanyControl::class)->approve($this->team);

    expect(array_map(fn ($command) => $command['SendingStatus'], $this->ses->commands))->toBe(['DISABLED', 'ENABLED']);
});
