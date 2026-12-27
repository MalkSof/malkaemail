<?php

namespace App\Net;

class DnsResolver
{
    /** @return list<string>|null null when the lookup failed */
    public function txt(string $name): ?array
    {
        $records = @dns_get_record($name, DNS_TXT);

        return $records === false ? null : array_map(
            fn (array $record): string => implode('', $record['entries'] ?? [$record['txt'] ?? '']),
            $records,
        );
    }

    /** @return list<string> IPv4 and IPv6 addresses */
    public function addresses(string $host): array
    {
        $records = [
            ...(@dns_get_record($host, DNS_A) ?: []),
            ...(@dns_get_record($host, DNS_AAAA) ?: []),
        ];

        return array_values(array_filter(array_map(
            fn (array $record): ?string => $record['ip'] ?? $record['ipv6'] ?? null,
            $records,
        )));
    }
}
