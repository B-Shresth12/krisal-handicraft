<?php

namespace App\Services;

use App\Models\OrderCounter;
use Illuminate\Support\Facades\DB;

class OrderReferenceGenerator
{
    /**
     * Allocate the next per-year order number and format it as
     * KRISAL-YYYY-00001.
     */
    public function next(?int $year = null): string
    {
        $year ??= (int) now()->format('Y');

        return DB::transaction(function () use ($year): string {
            $counter = OrderCounter::query()
                ->whereKey($year)
                ->lockForUpdate()
                ->first();

            if ($counter === null) {
                OrderCounter::query()->insertOrIgnore([
                    'year' => $year,
                    'last_number' => 0,
                ]);

                $counter = OrderCounter::query()
                    ->whereKey($year)
                    ->lockForUpdate()
                    ->firstOrFail();
            }

            $counter->increment('last_number');

            return sprintf('KRISAL-%d-%05d', $year, $counter->last_number);
        });
    }
}
