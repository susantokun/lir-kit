<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * Isi `php artisan db:seed`, sama di setiap database. DemoSeeder hanya jalan selama APP_ENV=local; tambahkan seeder
     * milik aplikasi di sini.
     */
    public function run(): void
    {
        $this->call(DemoSeeder::class);
    }
}
