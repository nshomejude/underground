<?php

declare(strict_types=1);

namespace Shared\Bus;

use Illuminate\Contracts\Container\Container;

/**
 * STAND-IN for the shared core's command bus (same contract). Replaced at merge.
 * Handler for X is class X.'Handler' with a public __invoke(X).
 */
class CommandBus
{
    public function __construct(private readonly Container $container) {}

    public function dispatch(object $command): mixed
    {
        $handler = $this->container->make($command::class.'Handler');

        return $handler($command);
    }
}
