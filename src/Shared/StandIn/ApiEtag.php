<?php

declare(strict_types=1);

namespace Shared\StandIn;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** STAND-IN for the core's `api.etag` middleware (see StandInServiceProvider). */
final class ApiEtag
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        if ($request->isMethod('GET') && $response->isSuccessful() && $response->getContent() !== false) {
            $etag = '"'.md5((string) $response->getContent()).'"';
            $response->headers->set('ETag', $etag);

            if ($request->headers->get('If-None-Match') === $etag) {
                return response('', 304, ['ETag' => $etag]);
            }
        }

        return $response;
    }
}
