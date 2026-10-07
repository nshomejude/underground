<?php

declare(strict_types=1);

namespace Tests\Feature\ApiProduct;

use Application\Payments\Commands\InitiatePayment;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/** The published OpenAPI document covers every /api/v1 operation once. */
final class OpenApiCompletenessTest extends TestCase
{
    use RefreshDatabase;

    public function test_every_api_route_is_documented_with_unique_operation_ids(): void
    {
        $doc = $this->getJson('/api/v1/openapi.json')->assertOk()->json();

        $documented = [];
        $ids = [];
        foreach ($doc['paths'] as $path => $methods) {
            foreach ($methods as $verb => $op) {
                if (! is_array($op) || ! isset($op['responses'])) {
                    continue;
                }
                $documented[] = [strtoupper($verb), $path];
                $ids[] = $op['operationId'] ?? '';
            }
        }

        $this->assertNotContains('', $ids, 'every operation has an operationId');
        $this->assertSame([], array_keys(array_filter(array_count_values($ids), fn (int $c) => $c > 1)), 'operationIds are unique');

        $missing = [];
        foreach (Route::getRoutes() as $route) {
            $uri = $route->uri();
            if (! str_starts_with($uri, 'api/v1/') || $uri === 'api/v1/openapi.json') {
                continue;
            }
            $path = '/'.substr($uri, strlen('api/v1/'));
            // A catch-all {param} route is documented by its concrete paths.
            $pattern = '#^'.str_replace('PARAM', '[^/]+', preg_quote((string) preg_replace('#\{\w+\??\}#', 'PARAM', $path), '#')).'$#';
            foreach (array_diff($route->methods(), ['HEAD']) as $method) {
                $hit = array_filter($documented, fn (array $d) => $d[0] === $method
                    && ($d[1] === preg_replace('#\{(\w+)\?\}#', '{$1}', $path) || preg_match($pattern, $d[1])));
                if ($hit === []) {
                    $missing[] = "{$method} {$path}";
                }
            }
        }

        $this->assertSame([], $missing, "Undocumented API operations:\n".implode("\n", $missing));

        // The payment purpose enum is generated from InitiatePayment::PURPOSES, never hard-coded.
        $json = (string) json_encode($doc);
        foreach (InitiatePayment::PURPOSES as $purpose) {
            $this->assertStringContainsString('"'.$purpose.'"', $json, $purpose);
        }
    }
}
