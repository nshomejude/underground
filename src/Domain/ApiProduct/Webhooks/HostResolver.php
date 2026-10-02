<?php

declare(strict_types=1);

namespace Domain\ApiProduct\Webhooks;

/** Resolves a hostname to its IP addresses (A and AAAA). Injectable so tests need no network. */
interface HostResolver
{
    /** @return list<string> */
    public function resolve(string $host): array;
}
