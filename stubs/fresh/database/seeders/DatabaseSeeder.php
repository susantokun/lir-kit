<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * What `php artisan db:seed` fills in, the same on every database. DemoSeeder only works while APP_ENV=local;
     * add the application's own seeders here.
     */
    public function run(): void
    {
        $this->call(DemoSeeder::class);
    }
}
