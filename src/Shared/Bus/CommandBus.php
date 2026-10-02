<?php

declare(strict_types=1);

namespace Shared\Bus;

use Illuminate\Contracts\Container\Container;
use Illuminate\Support\Facades\DB;

/**
 * STAND-IN for the shared core's command bus (same path and signature as the
 * contract). The handler for X is the class X.'Handler' in the same namespace;
 * it runs inside a database transaction. Replaced by the core's version at merge.
 */
class CommandBus
{
    public function __construct(private readonly Container $container) {}

    public function dispatch(object $command): mixed
    {
        $handler = $this->container->make($command::class.'Handler');

        return DB::transaction(static fn (): mixed => $handler($command));
    }
}
