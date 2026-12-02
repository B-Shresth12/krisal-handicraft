<?php

namespace Tests\Feature\Performance;

use App\Models\Product;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PerfCommandsGuardTest extends TestCase
{
    use RefreshDatabase;

    public function test_perf_commands_refuse_outside_a_local_perf_database(): void
    {
        foreach (['perf:seed-catalog', 'perf:purge', 'perf:explain', 'perf:benchmark'] as $command) {
            $this->artisan($command)
                ->expectsOutputToContain('Refusing to run')
                ->assertFailed();
        }

        $this->assertSame(0, Product::query()->count());
    }

    public function test_a_local_environment_alone_is_not_enough(): void
    {
        $this->app['env'] = 'local';

        $this->artisan('perf:seed-catalog', ['--products' => 1])
            ->expectsOutputToContain('Refusing to run')
            ->assertFailed();

        $this->assertSame(0, Product::query()->count());
    }
}
