<?php

declare(strict_types=1);

namespace Database\Seeders;

use Illuminate\Database\Seeder;

/**
 * Orquestra os seeders da empresa modelo de demonstração, na ordem de dependências:
 * tenant/usuários/módulos → cadastros base → documentos técnicos → rastreabilidade.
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
