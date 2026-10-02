<?php

declare(strict_types=1);

namespace Shared\Bus;

use Closure;
use Shared\Bus\Middleware\CommandMiddleware;

/** Runs the command through the middleware pipeline (first listed = outermost) into its handler. */
final class LaravelCommandBus implements CommandBus
{
    /** @param list<CommandMiddleware> $middleware */
    public function __construct(
        private readonly HandlerResolver $handlers,
        private readonly array $middleware = [],
    ) {}

    /** @return list<class-string<CommandMiddleware>> */
    public function middlewareClasses(): array
    {
        return array_map(static fn (CommandMiddleware $m): string => $m::class, $this->middleware);
    }

    public function dispatch(object $command): mixed
    {
        $core = fn (object $c): mixed => ($this->handlers->resolve($c))($c);

        $pipeline = array_reduce(
            array_reverse($this->middleware),
            static fn (Closure $next, CommandMiddleware $m): Closure => static fn (object $c): mixed => $m->handle($c, $next),
            $core,
        );

        return $pipeline($command);
    }
}
