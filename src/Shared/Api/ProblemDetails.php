<?php

declare(strict_types=1);

namespace Shared\Api;

use Illuminate\Http\JsonResponse;
use Symfony\Component\HttpFoundation\Response;

/** RFC 7807 problem+json responses. */
final class ProblemDetails
{
    public const MEDIA_TYPE = 'application/problem+json';

    /**
     * @param  array<string, mixed>  $extensions  extra members (e.g. errors, required_scope)
     * @param  array<string, string>  $headers
     */
    public static function make(
        int $status,
        string $slug,
        ?string $detail = null,
        array $extensions = [],
        array $headers = [],
    ): JsonResponse {
        $body = array_filter([
            'type' => rtrim((string) config('api.problem_base_uri'), '/').'/'.$slug,
            'title' => Response::$statusTexts[$status] ?? 'Error',
            'status' => $status,
            'detail' => $detail,
        ], static fn (mixed $v): bool => $v !== null) + $extensions;

        return new JsonResponse($body, $status, $headers + ['Content-Type' => self::MEDIA_TYPE]);
    }
}
