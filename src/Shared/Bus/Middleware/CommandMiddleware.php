<?php

declare(strict_types=1);

namespace Shared\Bus\Middleware;

use Closure;

interface CommandMiddleware
{
    /** @param Closure(object): mixed $next */
    public function handle(object $command, Closure $next): mixed;
}
