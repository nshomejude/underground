<?php

declare(strict_types=1);

namespace Shared\Bus;

use Illuminate\Contracts\Container\Container;
use Illuminate\Support\Facades\DB;

/**
 * STAND-IN for the shared core's command bus (same contract). Replaced at merge.
 * Handler for X is class X.'Handler' with a public __invoke(X). The handler runs in a DB transaction.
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
