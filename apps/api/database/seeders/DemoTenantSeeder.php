<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Enums\UserRole;
use App\Models\Tenant;
use App\Models\TenantModuleSetting;
use App\Models\User;
use App\Services\TenantContext;
use App\Support\Catalog\ModuleKey;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

/**
 * Creates/updates the demo tenant, its 4 users, and the 12 active modules.
 * Credentials below are for demo/development only and must never be used in production.
 */
class DemoTenantSeeder extends Seeder
{
    public const TENANT_ID = 'a11ce000-0000-4000-8000-000000000018';

    public const TENANT_NAME = 'Solda Forte Engenharia';

    public const DEMO_PASSWORD = 'Werp123!';

    /**
     * @var list<array{name: string, email: string, role: UserRole}>
     */
    public const USERS = [
        ['name' => 'Mariana Souza', 'email' => 'admin@soldaforte.example', 'role' => UserRole::Admin],
        ['name' => 'Rafael Lima', 'email' => 'engineer@soldaforte.example', 'role' => UserRole::Engineer],
        ['name' => 'Camila Rocha', 'email' => 'inspector@soldaforte.example', 'role' => UserRole::Inspector],
        ['name' => 'João Pereira', 'email' => 'viewer@soldaforte.example', 'role' => UserRole::Viewer],
    ];

    public function run(): void
    {
        app(TenantContext::class)->run(self::TENANT_ID, function (): void {
            $tenant = Tenant::query()->whereKey(self::TENANT_ID)->first();

            if ($tenant === null) {
                $tenant = new Tenant;
                $tenant->id = self::TENANT_ID;
            }

            $tenant->fill([
                'name' => self::TENANT_NAME,
                'cnpj' => '48.712.905/0001-64',
                'plan' => 'mvp',
                'storage_limit_bytes' => 1073741824,
                'storage_used_bytes' => 0,
            ]);
            $tenant->save();

            foreach (ModuleKey::values() as $moduleKey) {
                TenantModuleSetting::query()->updateOrCreate(
                    [
                        'tenant_id' => self::TENANT_ID,
                        'module_key' => $moduleKey,
                    ],
                    [
                        'is_enabled' => true,
                        'hidden_columns' => [],
                    ]
                );
            }

            foreach (self::USERS as $user) {
                User::query()->updateOrCreate(
                    [
                        'tenant_id' => self::TENANT_ID,
                        'email' => $user['email'],
                    ],
                    [
                        'name' => $user['name'],
                        'password' => Hash::make(self::DEMO_PASSWORD),
                        'role' => $user['role'],
                        'is_active' => true,
                    ]
                );
            }
        });
    }
}
