<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * Nothing to seed on the live site: leagues come from config and
     * FootyStats (php artisan fp:sync-leagues). For local preview data run
     * php artisan db:seed --class=DemoSeeder.
     */
    public function run(): void {}
}
