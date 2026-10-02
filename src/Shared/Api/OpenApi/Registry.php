<?php

declare(strict_types=1);

namespace Shared\Api\OpenApi;

/** STAND-IN for the shared core's OpenAPI operation registry. Replaced at merge. */
final class Registry
{
    /** @var array<string, array<string, mixed>> keyed "METHOD /path" */
    private static array $operations = [];

    /** @param  array<string, mixed>  $operation */
    public static function register(string $method, string $path, array $operation): void
    {
        self::$operations[strtoupper($method).' '.$path] = $operation;
    }

    /** @return array<string, array<string, mixed>> */
    public static function all(): array
    {
        return self::$operations;
    }
}
