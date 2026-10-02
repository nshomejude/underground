<?php

declare(strict_types=1);

namespace Shared\Bus;

/** Queries run straight into their handler: no middleware. */
final class LaravelQueryBus implements QueryBus
{
    public function __construct(private readonly HandlerResolver $handlers) {}

    public function ask(object $query): mixed
    {
        return ($this->handlers->resolve($query))($query);
    }
}
