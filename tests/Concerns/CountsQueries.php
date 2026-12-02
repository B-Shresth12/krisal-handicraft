<?php

namespace Tests\Concerns;

use Closure;
use Illuminate\Support\Facades\DB;

/**
 * Query-count assertions built on the connection's query log.
 */
trait CountsQueries
{
    /**
     * Run the callback and return the SQL statements it executed.
     *
     * @return array<int, string>
     */
    protected function queriesDuring(Closure $callback): array
    {
        $connection = DB::connection();
        $connection->flushQueryLog();
        $connection->enableQueryLog();

        try {
            $callback();
        } finally {
            $log = $connection->getQueryLog();
            $connection->disableQueryLog();
            $connection->flushQueryLog();
        }

        return array_column($log, 'query');
    }

    protected function countQueries(Closure $callback): int
    {
        return count($this->queriesDuring($callback));
    }

    protected function assertQueryCountAtMost(int $max, Closure $callback, string $label = ''): int
    {
        $queries = $this->queriesDuring($callback);

        $this->assertLessThanOrEqual(
            $max,
            count($queries),
            sprintf("%s ran %d queries (max %d):\n%s", $label ?: 'Callback', count($queries), $max, implode("\n", $queries)),
        );

        return count($queries);
    }

    /**
     * The N+1 guard: the large run may not issue more queries than the small
     * one (plus tolerance).
     */
    protected function assertQueryCountDoesNotScale(Closure $small, Closure $large, int $tolerance = 1, string $label = ''): void
    {
        $smallCount = $this->countQueries($small);
        $largeQueries = $this->queriesDuring($large);

        $this->assertLessThanOrEqual(
            $smallCount + $tolerance,
            count($largeQueries),
            sprintf("%s: small run %d queries, large run %d:\n%s", $label ?: 'Callback', $smallCount, count($largeQueries), implode("\n", $largeQueries)),
        );
    }
}
