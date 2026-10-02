<?php

declare(strict_types=1);

namespace Shared\Api\OpenApi;

use Illuminate\Http\JsonResponse;

final class OpenApiController
{
    public function __invoke(Registry $registry): JsonResponse
    {
        return response()->json($registry->toArray(), 200, ['Content-Type' => 'application/vnd.oai.openapi+json;version=3.1.0']);
    }
}
