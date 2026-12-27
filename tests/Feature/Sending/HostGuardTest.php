<?php

use App\Net\HostGuard;
use App\Net\UnsafeHost;
use Tests\Support\FakeDns;

it('rejects internal addresses', function (string $ip) {
    $dns = FakeDns::install();
    $dns->hosts['evil.example'] = [$ip];

    expect(fn () => app(HostGuard::class)->resolve('evil.example'))->toThrow(UnsafeHost::class)
        ->and(fn () => app(HostGuard::class)->resolve($ip))->toThrow(UnsafeHost::class);
})->with([
    '127.0.0.1', '10.0.0.5', '172.16.0.1', '192.168.1.1', '169.254.169.254', '100.64.0.1', '0.0.0.0',
    '168.63.129.16', '224.0.0.1', '255.255.255.255', '::1', '::', 'fe80::1', 'fc00::1', 'fd00:ec2::254',
    '::ffff:127.0.0.1', '::ffff:169.254.169.254', '64:ff9b::a9fe:a9fe', '2002:7f00:1::',
]);

it('rejects a host when any of its addresses is internal', function () {
    FakeDns::install()->hosts['mixed.example'] = ['8.8.8.8', '10.0.0.1'];

    app(HostGuard::class)->resolve('mixed.example');
})->throws(UnsafeHost::class);

it('rejects hosts that do not resolve and odd IP notations', function (string $host) {
    FakeDns::install();

    app(HostGuard::class)->resolve($host);
})->with(['missing.example', '2130706433', '0x7f000001', '127.1', 'localhost'])->throws(UnsafeHost::class);

it('returns the checked address, not the name', function () {
    FakeDns::install()->hosts['smtp.example'] = ['8.8.8.8'];

    expect(app(HostGuard::class)->resolve('smtp.example'))->toBe('8.8.8.8');
});

it('allows internal hosts only when the administrator lists them', function () {
    FakeDns::install();
    config(['malka.trusted_smtp_hosts' => ['mailpit']]);

    expect(app(HostGuard::class)->resolve('mailpit'))->toBe('mailpit');
});
