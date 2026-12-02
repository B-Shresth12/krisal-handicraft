<?php

namespace App\Console\Commands;

use App\Console\Commands\Concerns\GuardsPerfDatabase;
use App\Support\CatalogCache;
use App\Support\Perf\EndpointProfiler;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * EXPLAINs every SELECT the hot public endpoints run on a cold cache.
 */
class PerfExplain extends Command
{
    use GuardsPerfDatabase;

    protected $signature = 'perf:explain {--all : Show every plan row, not only suspicious ones}';

    protected $description = 'EXPLAIN the SQL of the hot storefront endpoints (cold cache) on a _perf database';

    public function handle(EndpointProfiler $profiler, CatalogCache $cache): int
    {
        if ($this->refusesToRun()) {
            return self::FAILURE;
        }

        $productId = (string) DB::table('products')->where('public_id', 'like', 'perf-%')->where('is_active', true)->orderBy('id')->value('public_id');
        $category = (string) DB::table('categories')->where('slug', 'like', 'perf-cat-%')->orderBy('id')->value('slug');

        if ($productId === '') {
            $this->error('No synthetic catalog; run perf:seed-catalog first.');

            return self::FAILURE;
        }

        $rows = [];

        foreach (EndpointProfiler::endpoints($productId, $category) as $label => $uri) {
            $cache->bump();
            $run = $profiler->run('GET', $uri);

            foreach ($profiler->explain($run['queries']) as $plan) {
                if ($this->option('all') || EndpointProfiler::isSuspicious($plan)) {
                    $rows[] = [$label, $plan['table'], $plan['type'], $plan['key'] ?: '-', $plan['rows'], Str::limit($plan['extra'], 50), Str::limit($plan['query'], 70)];
                }
            }
        }

        if ($rows === []) {
            $this->info('No full scans or large filesorts on the hot endpoints.');

            return self::SUCCESS;
        }

        $this->table(['Endpoint', 'Table', 'Type', 'Key', 'Rows', 'Extra', 'SQL'], $rows);

        return self::SUCCESS;
    }
}
