<?php

declare(strict_types=1);

namespace Application\ApiProduct\Queries;

use Shared\Api\OpenApi\Registry;

final class GetDeveloperDocsHandler
{
    /** Spec accessor names tried on the core's Registry, in order (the contract names no method). */
    private const SPEC_METHODS = ['document', 'spec', 'toArray', 'build', 'generate'];

    public function __construct(private readonly Registry $registry) {}

    /** @return array<string, mixed> */
    public function __invoke(GetDeveloperDocs $query): array
    {
        $spec = $this->spec();
        $groups = [];

        foreach ((array) ($spec['paths'] ?? []) as $path => $methods) {
            foreach ((array) $methods as $method => $op) {
                if (! is_array($op)) {
                    continue;
                }
                $tag = (string) ($op['tags'][0] ?? 'General');
                $groups[$tag][] = [
                    'method' => strtoupper((string) $method),
                    'path' => (string) $path,
                    'summary' => (string) ($op['summary'] ?? ''),
                    'description' => (string) ($op['description'] ?? ''),
                    'scope' => $op['x-required-scope'] ?? (is_array($op['security'][0] ?? null) ? (array_values($op['security'][0])[0][0] ?? null) : null),
                    'responses' => collect((array) ($op['responses'] ?? []))->map(fn ($r) => (string) ($r['description'] ?? ''))->all(),
                    'operationId' => (string) ($op['operationId'] ?? ''),
                ];
            }
        }
        ksort($groups);

        return [
            'info' => (array) ($spec['info'] ?? []),
            'server' => (string) ($spec['servers'][0]['url'] ?? url('/api/v1')),
            'groups' => $groups,
            'scopes' => (array) config('api.scopes', []),
            'events' => (array) config('api.webhooks.events', []),
        ];
    }

    /** @return array<string, mixed> */
    private function spec(): array
    {
        foreach (self::SPEC_METHODS as $method) {
            if (method_exists($this->registry, $method)) {
                return (array) $this->registry->{$method}();
            }
        }

        return [];
    }
}
