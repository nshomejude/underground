<?php

declare(strict_types=1);

namespace Shared\Api\OpenApi;

/**
 * STAND-IN for the shared core's OpenAPI operation registry.
 * Contexts register their operations; GET /api/v1/openapi.json serves document().
 */
class Registry
{
    /** @var array<string, array<string, array<string, mixed>>> path => method => operation */
    private array $paths = [];

    /** @param  array<string, mixed>  $operation  OpenAPI operation object (summary, tags, security, responses ...) */
    public function operation(string $method, string $path, array $operation): void
    {
        $this->paths[$path][strtolower($method)] = $operation;
    }

    /** @return array<string, mixed> */
    public function document(): array
    {
        return [
            'openapi' => '3.1.0',
            'info' => ['title' => 'Underground Network API', 'version' => 'v1'],
            'servers' => [['url' => url('/api/v1')]],
            'paths' => $this->paths === [] ? (object) [] : $this->paths,
            'components' => ['securitySchemes' => ['apiKey' => ['type' => 'http', 'scheme' => 'bearer', 'description' => 'Personal API key']]],
        ];
    }
}
