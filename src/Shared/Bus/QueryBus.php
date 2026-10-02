<?php

declare(strict_types=1);

namespace Shared\Bus;

use Illuminate\Contracts\Container\Container;

/**
 * STAND-IN for the shared core's query bus (same path and signature as the
 * contract). The handler for X is the class X.'Handler' in the same namespace.
 */
class QueryBus
{
    public function __construct(private readonly Container $container) {}

    public function ask(object $query): mixed
    {
        return ($this->container->make($query::class.'Handler'))($query);
    }
}
