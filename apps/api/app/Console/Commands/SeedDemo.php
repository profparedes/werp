<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\User;
use App\Services\TenantContext;
use Database\Seeders\DemoSeeder;
use Database\Seeders\DemoTenantSeeder;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

final class SeedDemo extends Command
{
    protected $signature = 'werp:seed-demo
        {--fresh : Remove o tenant demo (e dados vinculados) antes de recriar os dados de demonstração}
        {--database= : Nome da conexão definida em config/database.php (padrão: conexão default)}';

    protected $description = 'Cria/atualiza o tenant de demonstração com dados fictícios realistas (seed idempotente)';

    public function handle(): int
    {
        $name = (string) ($this->option('database') ?: config('database.default'));

        if (! is_array(config("database.connections.{$name}"))) {
            $this->components->error("Conexão [{$name}] não encontrada em config/database.php.");

            return self::FAILURE;
        }

        $previousConnection = DB::getDefaultConnection();
        DB::setDefaultConnection($name);

        try {
            if ($this->option('fresh')) {
                $this->resetDemoTenant();
            }

            $this->call('db:seed', [
                '--class' => DemoSeeder::class,
                '--database' => $name,
                '--force' => true,
            ]);
        } finally {
            DB::setDefaultConnection($previousConnection);
        }

        $this->components->info('Tenant demo pronto para demonstração (credenciais apenas para dev/demo).');
        $this->table(['Item', 'Valor'], [
            ['Conexão', $name],
            ['Tenant ID', DemoTenantSeeder::TENANT_ID],
            ['Tenant', DemoTenantSeeder::TENANT_NAME],
            ['Admin', 'admin@soldaforte.example'],
            ['Engineer', 'engineer@soldaforte.example'],
            ['Inspector', 'inspector@soldaforte.example'],
            ['Viewer', 'viewer@soldaforte.example'],
            ['Senha (dev/demo)', DemoTenantSeeder::DEMO_PASSWORD],
            ['Reset seguro', 'php artisan werp:seed-demo --fresh --database=pgsql_migration'],
        ]);

        return self::SUCCESS;
    }

    /**
     * Removes demo tenant data in an order compatible with RESTRICT foreign keys.
     * Other tenants are unaffected.
     */
    private function resetDemoTenant(): void
    {
        app(TenantContext::class)->run(DemoTenantSeeder::TENANT_ID, function (): void {
            $tenantId = DemoTenantSeeder::TENANT_ID;

            $userIds = DB::table('users')->where('tenant_id', $tenantId)->pluck('id')->all();

            if ($userIds !== []) {
                DB::table('personal_access_tokens')
                    ->where('tokenable_type', (new User)->getMorphClass())
                    ->whereIn('tokenable_id', $userIds)
                    ->delete();
            }

            foreach ([
                'inspections',
                'joints',
                'ieis',
                'eps',
                'rqs',
                'rqps',
                'consumables',
                'equipments',
                'inspectors',
                'operational',
                'projects',
                'companies',
                'tenant_module_settings',
                'audit_log',
                'users',
            ] as $table) {
                DB::table($table)->where('tenant_id', $tenantId)->delete();
            }

            DB::table('tenants')->where('id', $tenantId)->delete();
        });
    }
}
