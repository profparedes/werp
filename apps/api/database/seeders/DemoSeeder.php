<?php

declare(strict_types=1);

namespace Database\Seeders;

use Illuminate\Database\Seeder;

/**
 * Orchestrates the demo company seeders in dependency order:
 * tenant/users/modules -> base records -> technical documents -> traceability.
 */
class DemoSeeder extends Seeder
{
    public function run(): void
    {
        $this->call([
            DemoTenantSeeder::class,
            DemoBaseRegistersSeeder::class,
            DemoTechnicalDocumentsSeeder::class,
            DemoTraceabilitySeeder::class,
        ]);
    }
}
