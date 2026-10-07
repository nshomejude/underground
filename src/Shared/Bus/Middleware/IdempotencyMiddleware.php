<?php

declare(strict_types=1);

namespace Shared\Bus\Middleware;

use Closure;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Shared\Bus\Actor;
use Shared\Bus\IdempotencyConflict;
use Throwable;

/**
 * When the current unsafe HTTP request carries an Idempotency-Key, a repeat of the
 * same command (same actor, key, command class and payload) replays the stored
 * result instead of running again. Only the outermost dispatch is guarded.
 * Stored results must be JSON-encodable (commands return identifiers or nothing).
 */
final class IdempotencyMiddleware implements CommandMiddleware
{
    /** An unfinished key older than this belongs to a request that died; a retry may take it over. */
    private const STALE_AFTER_MINUTES = 5;

    private int $depth = 0;

    public function handle(object $command, Closure $next): mixed
    {
        $key = $this->depth === 0 ? $this->key() : null;

        if ($key === null) {
            return $this->run($command, $next);
        }

        $scope = (Actor::id() ?? 'guest').'|'.$command::class;
        $hash = hash('sha256', serialize($command));

        $row = DB::table('idempotency_keys')->where('scope', $scope)->where('key', $key)->first();

        if ($row === null) {
            try {
                // Savepoint, so a duplicate does not abort an enclosing PostgreSQL transaction.
                DB::transaction(fn () => DB::table('idempotency_keys')->insert([
                    'scope' => $scope, 'key' => $key, 'request_hash' => $hash,
                    'completed' => false, 'created_at' => now(),
                ]));
            } catch (UniqueConstraintViolationException) {
                $row = DB::table('idempotency_keys')->where('scope', $scope)->where('key', $key)->first();
            }
        }

        if ($row !== null && $row->request_hash === $hash && ! $row->completed && $this->takeOverStale($scope, $key)) {
            $row = null;
        }

        if ($row !== null) {
            if ($row->request_hash !== $hash) {
                throw IdempotencyConflict::reused();
            }
            if (! $row->completed) {
                throw IdempotencyConflict::inProgress();
            }

            return $row->result === null ? null : json_decode($row->result, true);
        }

        try {
            $result = $this->run($command, $next);
        } catch (Throwable $e) {
            DB::table('idempotency_keys')->where('scope', $scope)->where('key', $key)->delete();

            throw $e;
        }

        DB::table('idempotency_keys')->where('scope', $scope)->where('key', $key)
            ->update(['completed' => true, 'result' => json_encode($result)]);

        return $result;
    }

    /** Claims a stale unfinished key; only one concurrent retry wins the update. */
    private function takeOverStale(string $scope, string $key): bool
    {
        return DB::table('idempotency_keys')->where('scope', $scope)->where('key', $key)
            ->where('completed', false)->where('created_at', '<', now()->subMinutes(self::STALE_AFTER_MINUTES))
            ->update(['created_at' => now()]) === 1;
    }

    private function run(object $command, Closure $next): mixed
    {
        $this->depth++;

        try {
            return $next($command);
        } finally {
            $this->depth--;
        }
    }

    private function key(): ?string
    {
        $request = app()->bound('request') ? app('request') : null;

        if (! $request instanceof Request || $request->isMethodSafe()) {
            return null;
        }

        $key = $request->header('Idempotency-Key');

        return is_string($key) && $key !== '' ? mb_substr($key, 0, 255) : null;
    }
}
