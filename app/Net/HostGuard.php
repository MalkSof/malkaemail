<?php

namespace App\Net;

use Symfony\Component\HttpFoundation\IpUtils;

/**
 * SSRF protection for every host typed by a user. Connect to the returned IP,
 * never to the name: a second lookup could answer something different.
 */
class HostGuard
{
    /** Ranges PHP's global range filter may accept but can reach internal hosts. */
    private const array BLOCKED = [
        '168.63.129.16/32', // Azure metadata
        '192.88.99.0/24',
        '224.0.0.0/4',
        '::ffff:0:0/96',
        '64:ff9b::/96',
        '64:ff9b:1::/48',
        '2001::/23',
        '2002::/16',
        'ff00::/8',
    ];

    public function __construct(private DnsResolver $dns) {}

    /** Hosts the server administrator trusts, such as an internal SMTP relay. */
    public function isTrusted(string $host): bool
    {
        return in_array(strtolower($host), config('malka.trusted_smtp_hosts'), true);
    }

    /** @throws UnsafeHost */
    public function resolve(string $host): string
    {
        if ($this->isTrusted($host)) {
            return $host;
        }

        $addresses = filter_var($host, FILTER_VALIDATE_IP) !== false ? [$host] : $this->dns->addresses($host);

        foreach ($addresses as $address) {
            if (! $this->isPublic($address)) {
                throw new UnsafeHost;
            }
        }

        return $addresses[0] ?? throw new UnsafeHost;
    }

    private function isPublic(string $ip): bool
    {
        return filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_GLOBAL_RANGE) !== false
            && ! IpUtils::isPrivateIp($ip)
            && ! IpUtils::checkIp($ip, self::BLOCKED);
    }
}
