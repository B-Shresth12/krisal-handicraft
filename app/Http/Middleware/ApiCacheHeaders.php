<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * HTTP caching for the API. Responses that carry an ETag (the public catalog
 * endpoints, see CatalogCache) are publicly cacheable and answer a matching
 * If-None-Match with 304. Everything else is per-shopper or a write, so it
 * is never stored by browsers or proxies.
 */
class ApiCacheHeaders
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        if ($request->isMethodCacheable() && $response->getStatusCode() === 200 && $response->headers->has('ETag')) {
            $response->headers->set('Cache-Control', 'public, max-age=0, must-revalidate, s-maxage=60');
            $response->isNotModified($request); // becomes an empty 304 when the ETag matches

            return $response;
        }

        $response->headers->set('Cache-Control', 'no-store, private');
        $response->setVary(implode(', ', array_unique([...$response->getVary(), 'Authorization', 'X-Guest-Token'])));

        return $response;
    }
}
