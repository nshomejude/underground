<?php

declare(strict_types=1);

namespace Shared\Bus\Middleware;

use Closure;
use Illuminate\Support\Facades\DB;
use Shared\Bus\Actor;
use Throwable;

/**
 * Outermost middleware: records every dispatched command (class, actor, outcome)
 * after it ran, outside the command's own transaction so failures are still logged.
 * Command payloads are deliberately not stored (they may carry secrets).
 */
final class AuditLogMiddleware implements CommandMiddleware
{
    public function handle(object $command, Closure $next): mixed
    {
        $started = hrtime(true);

        try {
            $result = $next($command);
        } catch (Throwable $e) {
            $this->write($command, 'failed', $started, $e::class.': '.mb_substr($e->getMessage(), 0, 500));

            throw $e;
        }

        $this->write($command, 'succeeded', $started);

        return $result;
    }

    private function write(object $command, string $outcome, int $started, ?string $error = null): void
    {
        try {
            $request = app()->bound('request') ? app('request') : null;

            DB::table('audit_logs')->insert([
                'command' => $command::class,
                'actor_id' => Actor::id(),
                'ip' => $request?->ip(),
                'outcome' => $outcome,
                'error' => $error,
                'duration_ms' => (int) ((hrtime(true) - $started) / 1_000_000),
                'created_at' => now(),
            ]);
        } catch (Throwable $e) {
            report($e); // never let auditing break the write path
        }
    }
}
