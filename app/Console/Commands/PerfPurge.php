<?php

namespace App\Console\Commands;

use App\Console\Commands\Concerns\GuardsPerfDatabase;
use App\Support\CatalogCache;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Removes every synthetic perf- row (children go with their parents through
 * the foreign keys' cascades) from a `_perf` database.
 */
class PerfPurge extends Command
{
    use GuardsPerfDatabase;

    protected $signature = 'perf:purge';

    protected $description = 'Delete the synthetic perf- catalog, customers and orders from a _perf database';

    public function handle(CatalogCache $cache): int
    {
        if ($this->refusesToRun()) {
            return self::FAILURE;
        }

        $deleted = DB::transaction(function (): array {
            $perfCustomers = DB::table('customers')->where('email', 'like', 'perf-%')->select('id');

            return [
                'orders' => DB::table('orders')->where('reference', 'like', 'PERF-%')->orWhereIn('customer_id', $perfCustomers)->delete(),
                'customers' => DB::table('customers')->where('email', 'like', 'perf-%')->delete(),
                'reviews' => DB::table('reviews')->where('source_ref', 'like', 'perf-%')->delete(),
                'products' => DB::table('products')->where('public_id', 'like', 'perf-%')->delete(),
                'collections' => DB::table('collections')->where('slug', 'like', 'perf-col-%')->delete(),
                'categories' => DB::table('categories')->where('slug', 'like', 'perf-cat-%')->delete(),
                'shipping zones' => DB::table('shipping_zones')->where('name', 'like', 'perf-%')->delete(),
            ];
        });

        $cache->bump();

        foreach ($deleted as $table => $count) {
            $this->line(sprintf('%-12s %d', $table, $count));
        }

        return self::SUCCESS;
    }
}
