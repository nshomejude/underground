<?php

declare(strict_types=1);

namespace Infrastructure\ApiProduct\Webhooks;

use Domain\ApiProduct\Webhooks\HostResolver;

final class DnsHostResolver implements HostResolver
{
    public function resolve(string $host): array
    {
        $ips = [];
        foreach ((array) @dns_get_record($host, DNS_A | DNS_AAAA) as $record) {
            $ips[] = $record['ip'] ?? $record['ipv6'] ?? null;
        }
        if ($ips === [] && ($v4 = @gethostbynamel($host)) !== false) {
            $ips = $v4;
        }

        return array_values(array_unique(array_filter($ips)));
    }
}
