<?php

declare(strict_types=1);

namespace Shared\Bus;

use Illuminate\Contracts\Container\Container;

/** Applies the X => XHandler convention and resolves handlers from the container. */
final class HandlerResolver
{
    public function __construct(private readonly Container $container) {}

    public function handlerClassFor(object $message): string
    {
        return $message::class.'Handler';
    }

    public function resolve(object $message): callable
    {
        $class = $this->handlerClassFor($message);

        if (! class_exists($class)) {
            throw HandlerNotFound::for($message, $class);
        }

        $handler = $this->container->make($class);

        if (! is_callable($handler)) {
            throw new HandlerNotFound(sprintf('Handler %s must define a public __invoke().', $class));
        }

        return $handler;
    }
}
