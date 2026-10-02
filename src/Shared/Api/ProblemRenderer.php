<?php

declare(strict_types=1);

namespace Shared\Api;

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Shared\Exceptions\DomainRuleViolation;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Throwable;

/** Maps any exception raised on /api/* to an application/problem+json response. */
final class ProblemRenderer
{
    public function render(Throwable $e, Request $request): ?JsonResponse
    {
        if (! $request->is('api/*')) {
            return null;
        }

        return match (true) {
            $e instanceof ValidationException => ProblemDetails::make(
                422, 'validation', 'The given data was invalid.', ['errors' => $e->errors()],
            ),
            $e instanceof AuthenticationException => ProblemDetails::make(
                401, 'unauthenticated', $e->getMessage() ?: 'Authentication required.', [], ['WWW-Authenticate' => 'Bearer'],
            ),
            $e instanceof AuthorizationException => ProblemDetails::make(403, 'forbidden', $e->getMessage() ?: 'This action is unauthorized.'),
            $e instanceof ModelNotFoundException, $e instanceof NotFoundHttpException => ProblemDetails::make(404, 'not-found', 'The requested resource was not found.'),
            $e instanceof ThrottleRequestsException => ProblemDetails::make(
                429, 'too-many-requests', 'Rate limit exceeded.', [], $this->headers($e),
            ),
            $e instanceof DomainRuleViolation => ProblemDetails::make($e->status(), $e->problem(), $e->getMessage(), $e->extensions()),
            $e instanceof \DomainException => ProblemDetails::make(422, 'domain-rule-violation', $e->getMessage()),
            $e instanceof HttpExceptionInterface => ProblemDetails::make(
                $e->getStatusCode(), $this->slug($e->getStatusCode()), $e->getMessage() ?: null, [], $this->headers($e),
            ),
            default => ProblemDetails::make(
                500, 'server-error', config('app.debug') ? $e->getMessage() : 'An unexpected error occurred.',
            ),
        };
    }

    /** @return array<string, string> */
    private function headers(HttpExceptionInterface $e): array
    {
        return array_map(static fn (mixed $v): string => (string) (is_array($v) ? $v[0] : $v), $e->getHeaders());
    }

    private function slug(int $status): string
    {
        return match ($status) {
            400 => 'bad-request', 401 => 'unauthenticated', 403 => 'forbidden', 404 => 'not-found',
            405 => 'method-not-allowed', 409 => 'conflict', 422 => 'validation', 429 => 'too-many-requests',
            default => 'http-'.$status,
        };
    }
}
