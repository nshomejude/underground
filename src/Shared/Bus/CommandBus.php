<?php

declare(strict_types=1);

namespace Shared\Bus;

/**
 * Write side. Handler convention: command class X is handled by X.'Handler'
 * (same namespace) exposing a public __invoke(X): mixed.
 */
interface CommandBus
{
    public function dispatch(object $command): mixed;
}
