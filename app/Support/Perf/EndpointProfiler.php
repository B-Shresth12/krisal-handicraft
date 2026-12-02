<?php

namespace App\Support\Perf;

use Illuminate\Contracts\Http\Kernel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Drives real requests through the HTTP kernel (full middleware stack) and
 * records time, status and the SQL each one ran. Used only by the perf:*
 * commands, which are guarded to `_perf` databases.
 */
final class EndpointProfiler
{
    private int $requests = 0;

    /**
     * The public read endpoints measured by perf:explain and perf:benchmark.
     *
     * @return array<string, string> label => URI
     */
    public static function endpoints(string $productId, string $categorySlug): array
    {
        return [
            'products (default 100)' => '/api/v1/products',
            'products page 1 x 24' => '/api/v1/products?page=1&perPage=24',
            'products page 100 x 24' => '/api/v1/products?page=100&perPage=24',
            'products category + price sort' => "/api/v1/products?category={$categorySlug}&sort=price_desc&page=1&perPage=24",
            'products in stock, rating sort' => '/api/v1/products?inStockOnly=1&sort=rating&page=1&perPage=24',
            'products search' => '/api/v1/products?search=lotus&page=1&perPage=24',
            'product detail' => "/api/v1/products/{$productId}",
            'related' => "/api/v1/products/{$productId}/related",
            'product reviews' => "/api/v1/products/{$productId}/reviews",
            'featured' => '/api/v1/products/featured?limit=8',
            'bestsellers' => '/api/v1/products/bestsellers?limit=8',
            'new arrivals' => '/api/v1/products/new-arrivals?limit=8',
            'categories' => '/api/v1/categories',
            'collections' => '/api/v1/collections',
            'reviews' => '/api/v1/reviews?limit=20',
            'bootstrap' => '/api/v1/bootstrap',
        ];
    }

    /**
     * @param  array<string, mixed>  $json
     * @return array{ms: float, status: int, queries: array<int, array{query: string, bindings: array<int, mixed>, time: float}>}
     */
    public function run(string $method, string $uri, array $json = [], array $headers = []): array
    {
        $server = [
            // A distinct client per request keeps the per-IP rate limiters out of the numbers.
            'REMOTE_ADDR' => sprintf('10.%d.%d.%d', ($this->requests >> 16) & 255, ($this->requests >> 8) & 255, $this->requests & 255),
            'HTTP_ACCEPT' => 'application/json',
        ];
        $this->requests++;

        foreach ($headers as $name => $value) {
            $server['HTTP_'.strtoupper(str_replace('-', '_', $name))] = $value;
        }

        $content = null;

        if ($json !== []) {
            $server['CONTENT_TYPE'] = 'application/json';
            $content = (string) json_encode($json);
        }

        $request = Request::create($uri, $method, [], [], [], $server, $content);
        $kernel = app(Kernel::class);

        $connection = DB::connection();
        $connection->flushQueryLog();
        $connection->enableQueryLog();

        $start = hrtime(true);
        $response = $kernel->handle($request);
        $ms = (hrtime(true) - $start) / 1e6;

        $kernel->terminate($request, $response);
        $queries = $connection->getQueryLog();
        $connection->disableQueryLog();
        $connection->flushQueryLog();

        return ['ms' => $ms, 'status' => $response->getStatusCode(), 'queries' => $queries];
    }

    /**
     * MySQL EXPLAIN rows of every SELECT the request ran.
     *
     * @param  array<int, array{query: string, bindings: array<int, mixed>, time: float}>  $queries
     * @return array<int, array{query: string, table: string, type: string, key: string, rows: int, extra: string}>
     */
    public function explain(array $queries): array
    {
        if (DB::connection()->getDriverName() !== 'mysql') {
            return [];
        }

        $plans = [];

        foreach ($queries as $query) {
            if (! preg_match('/^\s*(\(\s*)?select\b/i', $query['query']) || str_contains($query['query'], '`cache`')) {
                continue;
            }

            foreach (DB::select('explain '.$query['query'], $query['bindings']) as $row) {
                $plans[] = [
                    'query' => $query['query'],
                    'table' => (string) ($row->table ?? ''),
                    'type' => (string) ($row->type ?? ''),
                    'key' => (string) ($row->key ?? ''),
                    'rows' => (int) ($row->rows ?? 0),
                    'extra' => (string) ($row->Extra ?? ''),
                ];
            }
        }

        return $plans;
    }

    /**
     * A plan row worth a second look: a full scan of a non-trivial table, or a
     * filesort over many rows.
     *
     * @param  array{table: string, type: string, rows: int, extra: string}  $plan
     */
    public static function isSuspicious(array $plan): bool
    {
        return ($plan['type'] === 'ALL' && $plan['rows'] > 1000)
            || (str_contains($plan['extra'], 'filesort') && $plan['rows'] > 1000);
    }

    /**
     * @param  array<int, float>  $values
     */
    public static function percentile(array $values, float $percentile): float
    {
        if ($values === []) {
            return 0.0;
        }

        sort($values);
        $index = (int) ceil($percentile / 100 * count($values)) - 1;

        return $values[max(0, min(count($values) - 1, $index))];
    }
}
