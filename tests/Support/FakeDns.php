<?php

namespace Tests\Support;

use App\Net\DnsResolver;

class FakeDns extends DnsResolver
{
    /** @var array<string, list<string>|null> */
    public array $txt = [];

    /** @var array<string, list<string>> */
    public array $hosts = [];

    public static function install(): self
    {
        return app()->instance(DnsResolver::class, new self);
    }

    public function txt(string $name): ?array
    {
        return array_key_exists($name, $this->txt) ? $this->txt[$name] : [];
    }

    public function addresses(string $host): array
    {
        return $this->hosts[$host] ?? [];
    }
}
