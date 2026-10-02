<?php

declare(strict_types=1);

namespace Shared\Api\Http;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Middleware alias 'api.etag': strong ETag on successful GET/HEAD, 304 on If-None-Match. */
final class ETag
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        if (! $request->isMethod('GET') && ! $request->isMethod('HEAD')) {
            return $response;
        }
        if ($response->getStatusCode() !== 200 || $response->headers->has('ETag')) {
            return $response;
        }

        $etag = '"'.sha1((string) $response->getContent()).'"';
        $response->headers->set('ETag', $etag);
        $response->headers->set('Cache-Control', 'private, must-revalidate');
        $response->headers->set('Vary', 'Authorization');

        if ($this->matches($request->header('If-None-Match'), $etag)) {
            $response->setNotModified();
        }

        return $response;
    }

    private function matches(?string $header, string $etag): bool
    {
        if ($header === null || $header === '') {
            return false;
        }
        if (trim($header) === '*') {
            return true;
        }

        foreach (explode(',', $header) as $candidate) {
            if (preg_replace('/^\s*W\//', '', trim($candidate)) === $etag) {
                return true;
            }
        }

        return false;
    }
}
