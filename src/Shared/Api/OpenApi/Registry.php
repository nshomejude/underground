<?php

declare(strict_types=1);

namespace Shared\Api\OpenApi;

use InvalidArgumentException;

/**
 * Collects API operations and component schemas from every route group and renders
 * an OpenAPI 3.1 document. Register from a service provider's boot() or a routes file:
 *
 *   app(Registry::class)->add(new Operation('GET', '/connections', 'listConnections', 'List connections',
 *       tags: ['Connections'], scope: 'connections:read', paginated: true));
 */
final class Registry
{
    /** @var array<string, Operation> keyed by "METHOD path" */
    private array $operations = [];

    /** @var array<string, array<string, mixed>> */
    private array $schemas = [];

    public function add(Operation ...$operations): self
    {
        foreach ($operations as $operation) {
            $key = strtoupper($operation->method).' '.$operation->path;

            if (isset($this->operations[$key])) {
                throw new InvalidArgumentException("Operation {$key} is already registered.");
            }
            $this->operations[$key] = $operation;
        }

        return $this;
    }

    /** @param array<string, mixed> $schema JSON Schema */
    public function schema(string $name, array $schema): self
    {
        $this->schemas[$name] = $schema;

        return $this;
    }

    /** @return list<Operation> */
    public function operations(): array
    {
        return array_values($this->operations);
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        $paths = [];
        $tags = [];

        foreach ($this->operations as $operation) {
            $paths[$operation->path][strtolower($operation->method)] = $operation->toArray();
            foreach ($operation->tags as $tag) {
                $tags[$tag] = ['name' => $tag];
            }
        }
        ksort($paths);

        return [
            'openapi' => '3.1.0',
            'info' => [
                'title' => config('api.openapi.title'),
                'version' => config('api.openapi.version'),
                'description' => config('api.openapi.description'),
            ],
            'servers' => [['url' => rtrim((string) config('app.url'), '/').'/api/v1']],
            'tags' => array_values($tags),
            'paths' => (object) $paths,
            'components' => [
                'securitySchemes' => [
                    'ApiKey' => [
                        'type' => 'http',
                        'scheme' => 'bearer',
                        'description' => 'Member API key. Scopes: '.implode(', ', array_keys((array) config('api.scopes'))),
                    ],
                ],
                'schemas' => $this->schemas + [
                    'Problem' => [
                        'type' => 'object',
                        'description' => 'RFC 7807 problem details',
                        'required' => ['type', 'title', 'status'],
                        'properties' => [
                            'type' => ['type' => 'string', 'format' => 'uri'],
                            'title' => ['type' => 'string'],
                            'status' => ['type' => 'integer'],
                            'detail' => ['type' => 'string'],
                            'errors' => ['type' => 'object', 'additionalProperties' => ['type' => 'array', 'items' => ['type' => 'string']]],
                        ],
                    ],
                ],
            ],
            'x-scopes' => (object) config('api.scopes'),
        ];
    }
}
