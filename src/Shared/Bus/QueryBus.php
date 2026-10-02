<?php

declare(strict_types=1);

namespace Shared\Bus;

/**
 * Read side. Handler convention: query class X is handled by X.'Handler'
 * (same namespace) exposing a public __invoke(X): mixed.
 */
interface QueryBus
{
    public function ask(object $query): mixed;
}
