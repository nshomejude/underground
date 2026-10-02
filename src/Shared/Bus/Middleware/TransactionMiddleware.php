<?php

declare(strict_types=1);

namespace Shared\Bus\Middleware;

use Closure;
use Illuminate\Support\Facades\DB;

final class TransactionMiddleware implements CommandMiddleware
{
    public function handle(object $command, Closure $next): mixed
    {
        return DB::transaction(static fn (): mixed => $next($command));
    }
}
