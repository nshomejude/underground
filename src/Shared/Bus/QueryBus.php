<?php

declare(strict_types=1);

namespace Shared\Bus;

use Illuminate\Contracts\Container\Container;

/** STAND-IN for the shared core's query bus (same contract). Replaced at merge. */
class QueryBus
{
    public function __construct(private readonly Container $container) {}

    public function ask(object $query): mixed
    {
        $handler = $this->container->make($query::class.'Handler');

        return $handler($query);
    }
}
