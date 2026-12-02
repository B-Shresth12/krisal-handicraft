<?php

namespace App\Support;

use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Versioned response cache for the public catalog endpoints. Every key
 * embeds `catalog:version`; any change to storefront data bumps the version
 * (after commit), so old entries are never read again and simply expire.
 * Entries hold the encoded JSON and its ETag, so a warm hit runs no SQL and
 * no serialization.
 */
final class CatalogCache
{
    public const VERSION_KEY = 'catalog:version';

    /** Fresh for 10 minutes, then served stale for 5 more while one request refreshes it. */
    public const TTL = [600, 900];

    /** Longer searches are not cached: they are rare and would flood the key space. */
    public const MAX_CACHED_SEARCH_LENGTH = 64;

    public function version(): int
    {
        $version = Cache::get(self::VERSION_KEY);

        if ($version === null) {
            Cache::add(self::VERSION_KEY, 1);
            $version = Cache::get(self::VERSION_KEY, 1);
        }

        return (int) $version;
    }

    /**
     * Invalidate everything. Deferred to after the surrounding transaction
     * commits, so a concurrent reader cannot re-cache pre-commit data under
     * the new version; a rolled-back transaction bumps nothing.
     */
    public function bump(): void
    {
        DB::afterCommit(function (): void {
            Cache::add(self::VERSION_KEY, 1);
            Cache::increment(self::VERSION_KEY);
        });
    }

    /**
     * Serve the endpoint from cache, building (and caching) it on a miss.
     * Error responses (404s) are cached too: they also follow the version.
     *
     * @param  array<string, mixed>  $params
     * @param  Closure(): JsonResponse  $build
     */
    public function respond(string $endpoint, array $params, Closure $build): JsonResponse
    {
        $key = $this->key($endpoint, $params);

        if ($key === null) {
            return $build();
        }

        /** @var array{status: int, json: string, etag: string} $entry */
        $entry = Cache::flexible($key, self::TTL, function () use ($build): array {
            $response = $build();

            return [
                'status' => $response->getStatusCode(),
                'json' => (string) $response->getContent(),
                'etag' => self::etagFor((string) $response->getContent()),
            ];
        });

        $response = new JsonResponse($entry['json'], $entry['status'], [], 0, true);

        if ($entry['status'] === 200) {
            $response->headers->set('ETag', $entry['etag']);
        }

        return $response;
    }

    /**
     * Cache an arbitrary value under the catalog version (for responses that
     * are composed per request around a cached part, like /bootstrap).
     *
     * @template T
     *
     * @param  Closure(): T  $build
     * @return T
     */
    public function data(string $name, Closure $build): mixed
    {
        return Cache::flexible($this->key($name, []), self::TTL, $build);
    }

    /**
     * Attach an ETag to a response composed per request.
     */
    public static function withEtag(JsonResponse $response): JsonResponse
    {
        if ($response->getStatusCode() === 200) {
            $response->headers->set('ETag', self::etagFor((string) $response->getContent()));
        }

        return $response;
    }

    private static function etagFor(string $json): string
    {
        return '"'.hash('xxh128', $json).'"';
    }

    /**
     * Normalized key: empty values dropped, scalars trimmed, keys sorted, so
     * `?a=1&b=` and `?b=&a=1` share an entry.
     *
     * @param  array<string, mixed>  $params
     */
    private function key(string $endpoint, array $params): ?string
    {
        $normalized = [];

        foreach ($params as $name => $value) {
            if (is_bool($value)) {
                $value = $value ? '1' : '0';
            } elseif (! is_scalar($value) && $value !== null) {
                $value = json_encode($value);
            }

            $value = trim((string) $value);

            if ($value !== '') {
                $normalized[$name] = $value;
            }
        }

        if (mb_strlen($normalized['search'] ?? '') > self::MAX_CACHED_SEARCH_LENGTH) {
            return null;
        }

        ksort($normalized);

        return sprintf('catalog:%d:%s:%s', $this->version(), $endpoint, md5((string) json_encode($normalized)));
    }
}
