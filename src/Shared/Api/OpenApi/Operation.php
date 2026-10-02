<?php

declare(strict_types=1);

namespace Shared\Api\OpenApi;

/**
 * One API operation. `path` is relative to the /api/v1 server URL (e.g. '/connections/{id}').
 * `scope` null = public (no API key). Schemas are plain JSON Schema arrays or
 * ['$ref' => '#/components/schemas/Name'].
 */
final class Operation
{
    /**
     * @param  list<string>  $tags
     * @param  list<array<string, mixed>>  $parameters  extra OpenAPI parameter objects (path params are inferred)
     * @param  array<string, mixed>|null  $requestSchema  JSON body schema
     * @param  array<int, array{description: string, schema?: array<string, mixed>}>  $responses
     */
    public function __construct(
        public readonly string $method,
        public readonly string $path,
        public readonly string $operationId,
        public readonly string $summary,
        public readonly array $tags = [],
        public readonly ?string $scope = null,
        public readonly array $parameters = [],
        public readonly ?array $requestSchema = null,
        public readonly array $responses = [200 => ['description' => 'OK']],
        public readonly bool $paginated = false,
        public readonly bool $deprecated = false,
    ) {}

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        $parameters = $this->parameters;

        preg_match_all('/\{(\w+)\}/', $this->path, $m);
        foreach ($m[1] as $name) {
            $parameters[] = ['name' => $name, 'in' => 'path', 'required' => true, 'schema' => ['type' => 'string']];
        }

        if ($this->paginated) {
            $parameters[] = ['name' => 'cursor', 'in' => 'query', 'required' => false, 'schema' => ['type' => 'string']];
            $parameters[] = ['name' => 'limit', 'in' => 'query', 'required' => false, 'schema' => ['type' => 'integer', 'minimum' => 1, 'maximum' => (int) config('api.cursor.max_limit', 100)]];
        }

        $unsafe = ! in_array(strtoupper($this->method), ['GET', 'HEAD', 'OPTIONS'], true);
        if ($unsafe && $this->scope !== null) {
            $parameters[] = ['name' => 'Idempotency-Key', 'in' => 'header', 'required' => false, 'schema' => ['type' => 'string', 'maxLength' => 255]];
        }

        $responses = [];
        foreach ($this->responses as $status => $response) {
            $responses[(string) $status] = ['description' => $response['description']]
                + (isset($response['schema']) ? ['content' => ['application/json' => ['schema' => $response['schema']]]] : []);
        }

        $problem = ['application/problem+json' => ['schema' => ['$ref' => '#/components/schemas/Problem']]];
        if ($this->scope !== null) {
            $responses['401'] ??= ['description' => 'Missing or invalid API key', 'content' => $problem];
            $responses['403'] ??= ['description' => 'Scope, tier or membership does not permit this', 'content' => $problem];
            $responses['429'] ??= ['description' => 'Rate limit exceeded', 'content' => $problem];
        }
        if ($this->requestSchema !== null || $unsafe) {
            $responses['422'] ??= ['description' => 'Validation or business-rule failure', 'content' => $problem];
        }

        $operation = [
            'operationId' => $this->operationId,
            'summary' => $this->summary,
            'tags' => $this->tags,
            'responses' => $responses,
        ];

        if ($parameters !== []) {
            $operation['parameters'] = $parameters;
        }
        if ($this->requestSchema !== null) {
            $operation['requestBody'] = ['required' => true, 'content' => ['application/json' => ['schema' => $this->requestSchema]]];
        }
        if ($this->scope !== null) {
            $operation['security'] = [['ApiKey' => [$this->scope]]];
            $operation['x-required-scope'] = $this->scope;
        } else {
            $operation['security'] = [];
        }
        if ($this->deprecated) {
            $operation['deprecated'] = true;
        }

        return $operation;
    }
}
