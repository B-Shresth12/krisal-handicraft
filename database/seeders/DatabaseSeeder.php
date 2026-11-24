<?php

namespace Database\Seeders;

use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed the application's database.
     *
     * AdminUserSeeder requires ADMIN_EMAIL and ADMIN_PASSWORD to be set, so
     * there is never a default password created by the seeding process.
     */
    public function run(): void
    {
        $this->call(StoreSettingsSeeder::class);
        $this->call(CatalogSeeder::class);
        $this->call(ContentSeeder::class);
        $this->call(AdminUserSeeder::class);
    }
}
