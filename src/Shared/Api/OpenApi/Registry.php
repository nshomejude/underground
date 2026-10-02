<?php

declare(strict_types=1);

namespace Shared\Api\OpenApi;

/**
 * STAND-IN for the shared core's OpenAPI registry. Collects operation
 * definitions that the spec generator serialises. Replaced at merge.
 */
class Registry
{
    /** @var list<array{method: string, path: string, spec: array<string, mixed>}> */
    private array $operations = [];

    /** @param array<string, mixed> $spec */
    public function operation(string $method, string $path, array $spec): void
    {
        $this->operations[] = ['method' => strtolower($method), 'path' => $path, 'spec' => $spec];
    }

    /** @return list<array{method: string, path: string, spec: array<string, mixed>}> */
    public function all(): array
    {
        return $this->operations;
    }
}
