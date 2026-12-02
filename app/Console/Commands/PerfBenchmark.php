<?php

namespace App\Console\Commands;

use App\Console\Commands\Concerns\GuardsPerfDatabase;
use App\Support\CatalogCache;
use App\Support\Perf\EndpointProfiler;
use Illuminate\Console\Command;
use Illuminate\Foundation\Application;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Times the hot endpoints cold (fresh cache version) and warm through the full
 * HTTP stack, EXPLAINs their SQL and writes docs/performance-report.md.
 */
class PerfBenchmark extends Command
{
    use GuardsPerfDatabase;

    protected $signature = 'perf:benchmark
        {--iterations=30 : Warm requests per endpoint}
        {--report=docs/performance-report.md : Where to write the report}';

    protected $description = 'Benchmark the storefront API on a _perf database and write the performance report';

    public function handle(EndpointProfiler $profiler, CatalogCache $cache): int
    {
        if ($this->refusesToRun()) {
            return self::FAILURE;
        }

        $productId = (string) DB::table('products')->where('public_id', 'like', 'perf-%')->where('is_active', true)->where('stock_quantity', '>', 20)->orderBy('id')->value('public_id');
        $category = (string) DB::table('categories')->where('slug', 'like', 'perf-cat-%')->orderBy('id')->value('slug');

        if ($productId === '') {
            $this->error('No synthetic catalog; run perf:seed-catalog first.');

            return self::FAILURE;
        }

        $iterations = max(1, (int) $this->option('iterations'));
        $results = [];
        $suspicious = [];

        foreach (EndpointProfiler::endpoints($productId, $category) as $label => $uri) {
            $cache->bump();
            $cold = $profiler->run('GET', $uri);

            foreach ($profiler->explain($cold['queries']) as $plan) {
                if (EndpointProfiler::isSuspicious($plan)) {
                    $suspicious[] = [$label, $plan];
                }
            }

            $warm = [];
            $warmQueries = 0;

            for ($i = 0; $i < $iterations; $i++) {
                $run = $profiler->run('GET', $uri);
                $warm[] = $run['ms'];
                $warmQueries = count($run['queries']);
            }

            $results[] = [
                $label, $cold['status'],
                sprintf('%.1f', $cold['ms']), count($cold['queries']),
                sprintf('%.1f', EndpointProfiler::percentile($warm, 50)),
                sprintf('%.1f', EndpointProfiler::percentile($warm, 95)),
                $warmQueries,
            ];
            $this->line(sprintf('%-34s cold %7.1f ms / %2d q   warm p50 %6.1f ms', $label, $cold['ms'], count($cold['queries']), EndpointProfiler::percentile($warm, 50)));
        }

        $writes = $this->writes($profiler, $productId, min($iterations, 10));

        $report = $this->report($results, $writes, $suspicious, $iterations);
        file_put_contents(base_path((string) $this->option('report')), $report);
        $this->info('Report written to '.$this->option('report'));

        return self::SUCCESS;
    }

    /**
     * Uncached write paths: a 20-line quote and a 5-line checkout.
     *
     * @return array<int, array<int, mixed>>
     */
    private function writes(EndpointProfiler $profiler, string $productId, int $iterations): array
    {
        $ids = DB::table('products')->where('public_id', 'like', 'perf-%')->where('is_active', true)->where('stock_quantity', '>', 20)
            ->orderBy('id')->limit(20)->pluck('public_id')->all();

        $lines = array_map(fn (string $id): array => ['lineId' => $id, 'productId' => $id, 'color' => 'Bronze', 'size' => 'Small', 'quantity' => 1], $ids);

        $order = [
            'items' => array_map(fn (array $line): array => array_diff_key($line, ['lineId' => 1]), array_slice($lines, 0, 5)),
            'paymentMethod' => 'cod',
            'currency' => 'USD',
            'useShippingForBilling' => true,
            'shippingAddress' => ['fullName' => 'Perf Shopper', 'email' => 'perf-benchmark@example.test', 'phone' => '0000000000', 'address' => '1 Perf Street', 'city' => 'Perf City', 'province' => 'Perf', 'postalCode' => '00000', 'country' => 'United States'],
        ];

        $rows = [];

        foreach (['POST /cart/quote (20 lines)' => ['/api/v1/cart/quote', ['items' => $lines]], 'POST /orders (5 lines)' => ['/api/v1/orders', $order]] as $label => [$uri, $body]) {
            $times = [];
            $queries = 0;
            $status = 0;

            for ($i = 0; $i < $iterations; $i++) {
                $run = $profiler->run('POST', $uri, $body);
                $times[] = $run['ms'];
                $queries = count($run['queries']);
                $status = $run['status'];
            }

            $rows[] = [$label, $status, sprintf('%.1f', EndpointProfiler::percentile($times, 50)), sprintf('%.1f', EndpointProfiler::percentile($times, 95)), $queries];
            $this->line(sprintf('%-34s p50 %6.1f ms / %2d q (HTTP %d)', $label, EndpointProfiler::percentile($times, 50), $queries, $status));
        }

        return $rows;
    }

    /**
     * @param  array<int, array<int, mixed>>  $results
     * @param  array<int, array<int, mixed>>  $writes
     * @param  array<int, array{0: string, 1: array<string, mixed>}>  $suspicious
     */
    private function report(array $results, array $writes, array $suspicious, int $iterations): string
    {
        $count = fn (string $table, string $column, string $prefix): int => DB::table($table)->where($column, 'like', $prefix.'%')->count();
        $version = DB::connection()->getDriverName() === 'mysql' ? (string) DB::selectOne('select version() as v')->v : DB::connection()->getDriverName();

        $out = ['# Performance report', '', 'Generated by `php artisan perf:benchmark` on '.now()->toDateTimeString().'. Do not edit by hand; rerun the command.', ''];
        $out[] = '## Environment';
        $out[] = '';
        $out[] = sprintf('- PHP %s, Laravel %s, %s %s', PHP_VERSION, Application::VERSION, DB::connection()->getDriverName(), $version);
        $out[] = sprintf('- Cache store: `%s`; APP_DEBUG %s', config('cache.default'), config('app.debug') ? 'on' : 'off');
        $out[] = sprintf('- Synthetic data: %d products (%d reviews, %d orders)', $count('products', 'public_id', 'perf-'), $count('reviews', 'source_ref', 'perf-'), $count('orders', 'reference', 'PERF-'));
        $out[] = sprintf('- Warm runs: %d per endpoint; times are in-process (full middleware stack, no network)', $iterations);
        $out[] = '';
        $out[] = '## Public read endpoints';
        $out[] = '';
        $out[] = '| Endpoint | Status | Cold ms | Cold queries | Warm p50 ms | Warm p95 ms | Warm queries |';
        $out[] = '|---|---|---|---|---|---|---|';

        foreach ($results as $row) {
            $out[] = '| '.implode(' | ', $row).' |';
        }

        $out[] = '';
        $out[] = 'Cold = first request after a catalog version bump (cache miss). Warm queries are cache-store reads only when the store is `database`; with `redis` they are 0.';
        $out[] = '';
        $out[] = '## Uncached write paths';
        $out[] = '';
        $out[] = '| Endpoint | Status | p50 ms | p95 ms | Queries |';
        $out[] = '|---|---|---|---|---|';

        foreach ($writes as $row) {
            $out[] = '| '.implode(' | ', $row).' |';
        }

        $out[] = '';
        $out[] = '## EXPLAIN findings';
        $out[] = '';

        if ($suspicious === []) {
            $out[] = 'No full table scans or filesorts over more than 1000 rows on the cold paths.';
        } else {
            $out[] = '| Endpoint | Table | Type | Key | Rows | Extra | SQL |';
            $out[] = '|---|---|---|---|---|---|---|';

            foreach ($suspicious as [$label, $plan]) {
                $out[] = sprintf('| %s | %s | %s | %s | %d | %s | `%s` |', $label, $plan['table'], $plan['type'], $plan['key'] ?: '-', $plan['rows'], $plan['extra'], str_replace('|', '\|', Str::limit($plan['query'], 120)));
            }
        }

        $out[] = '';

        return implode("\n", $out);
    }
}
