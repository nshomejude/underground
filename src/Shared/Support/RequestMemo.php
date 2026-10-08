<?php

declare(strict_types=1);

namespace Shared\Support;

use Closure;
use Illuminate\Http\Request;
use WeakMap;

/**
 * Per-request memoization. Values live as long as the current routed HTTP
 * request object, so they never leak into the next request (including
 * successive requests in one test) or across jobs in a long-running worker:
 * outside a routed request the callback simply runs every time.
 */
final class RequestMemo
{
    /** @var WeakMap<Request, array<string, mixed>>|null */
    private static ?WeakMap $store = null;

    /**
     * @template T
     *
     * @param  Closure(): T  $callback
     * @return T
     */
    public static function remember(string $key, Closure $callback): mixed
    {
        $request = self::request();
        if ($request === null) {
            return $callback();
        }

        self::$store ??= new WeakMap;
        $bucket = self::$store[$request] ?? [];
        if (array_key_exists($key, $bucket)) {
            return $bucket[$key];
        }

        $bucket[$key] = $value = $callback();
        self::$store[$request] = $bucket;

        return $value;
    }

    public static function forget(string $key): void
    {
        $request = self::request();
        if ($request !== null && self::$store !== null && isset(self::$store[$request])) {
            $bucket = self::$store[$request];
            unset($bucket[$key]);
            self::$store[$request] = $bucket;
        }
    }

    private static function request(): ?Request
    {
        $request = app()->bound('request') ? app('request') : null;

        return $request instanceof Request && $request->route() !== null ? $request : null;
    }
}
