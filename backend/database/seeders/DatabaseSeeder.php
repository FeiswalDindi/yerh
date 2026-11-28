<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * Seed baseline production-safe platform CMS, editorial, forum, and group records.
     */
    public function run(): void
    {
        $this->call([
            PlatformContentSeeder::class,
        ]);
    }
}
