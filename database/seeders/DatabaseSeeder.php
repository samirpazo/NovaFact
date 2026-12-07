<?php

namespace Database\Seeders;

use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed base application data.
     * For PostgreSQL bootstrap, see scripts/seed_novafact_bootstrap.sql.
     */
    public function run(): void
    {
        // Intentionally empty: companies, establishments, series and API credentials
        // are provisioned explicitly per environment without default user accounts.
    }
}
