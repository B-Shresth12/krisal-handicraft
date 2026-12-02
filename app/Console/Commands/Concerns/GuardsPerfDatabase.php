<?php

namespace App\Console\Commands\Concerns;

use Illuminate\Support\Facades\DB;

/**
 * The perf commands write or scan large synthetic datasets. They refuse to
 * run anywhere but a local environment pointed at a database whose name ends
 * in `_perf`, so they can never touch real store data.
 */
trait GuardsPerfDatabase
{
    protected function refusesToRun(): bool
    {
        $database = (string) DB::connection()->getDatabaseName();

        if (app()->environment('local') && str_ends_with($database, '_perf')) {
            return false;
        }

        $this->error(sprintf(
            'Refusing to run: needs APP_ENV=local and a database name ending in "_perf" (env "%s", database "%s").',
            app()->environment(),
            $database,
        ));
        $this->line('Example: DB_DATABASE=krusal_handicraft_perf php artisan migrate && DB_DATABASE=krusal_handicraft_perf php artisan '.$this->getName());

        return true;
    }
}
