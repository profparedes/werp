<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class RlsMigrationTest extends TestCase
{
    use RefreshDatabase;

    public function test_rls_policies_exist_for_core_tables_on_postgres(): void
    {
        if (DB::connection()->getDriverName() !== 'pgsql') {
            $this->markTestSkipped('As policies de RLS só são criadas no PostgreSQL; os testes padrão usam SQLite.');
        }

        foreach ([
            'tenants',
            'users',
            'tenant_module_settings',
            'audit_log',
            'companies',
            'projects',
            'welders',
            'operational',
            'inspectors',
            'equipments',
            'consumables',
            'rqs',
            'rqps',
            'eps',
            'ieis',
            'joints',
            'inspections',
            'folders',
            'files',
            'file_links',
        ] as $table) {
            $relation = DB::selectOne(
                'select relrowsecurity from pg_class where relname = ? and relnamespace = ?::regnamespace',
                [$table, 'public']
            );

            $this->assertNotNull($relation, "Tabela {$table} não encontrada no schema public.");
            $this->assertTrue((bool) $relation->relrowsecurity, "RLS não está habilitada em {$table}.");

            $policy = DB::selectOne(
                'select policyname from pg_policies where schemaname = ? and tablename = ? and policyname = ?',
                ['public', $table, "{$table}_tenant_isolation"]
            );

            $this->assertNotNull($policy, "Policy de isolamento ausente em {$table}.");
        }
    }

    public function test_auth_lookup_function_is_security_definer_with_safe_search_path(): void
    {
        if (DB::connection()->getDriverName() !== 'pgsql') {
            $this->markTestSkipped('A função de lookup só existe no PostgreSQL; os testes padrão usam SQLite.');
        }

        $function = DB::selectOne(
            "select prosecdef, proconfig from pg_proc where proname = 'werp_auth_lookup_user'"
        );

        $this->assertNotNull($function);
        $this->assertTrue((bool) $function->prosecdef);

        $config = is_array($function->proconfig)
            ? implode(',', $function->proconfig)
            : (string) $function->proconfig;

        $this->assertStringContainsString('search_path=', $config);
        $this->assertStringContainsString('public', $config);
        $this->assertStringContainsString('pg_temp', $config);
    }

    public function test_job_tenant_list_function_is_security_definer_with_safe_search_path(): void
    {
        if (DB::connection()->getDriverName() !== 'pgsql') {
            $this->markTestSkipped('A função do job de alertas só existe no PostgreSQL; os testes padrão usam SQLite.');
        }

        $function = DB::selectOne(
            "select prosecdef, proconfig from pg_proc where proname = 'werp_job_list_tenant_ids'"
        );

        $this->assertNotNull($function);
        $this->assertTrue((bool) $function->prosecdef);

        $config = is_array($function->proconfig)
            ? implode(',', $function->proconfig)
            : (string) $function->proconfig;

        $this->assertStringContainsString('search_path=', $config);
        $this->assertStringContainsString('public', $config);
        $this->assertStringContainsString('pg_temp', $config);
    }

    public function test_auth_lookup_function_returns_auth_columns_on_postgres(): void
    {
        if (DB::connection()->getDriverName() !== 'pgsql') {
            $this->markTestSkipped('A função de lookup só existe no PostgreSQL; os testes padrão usam SQLite.');
        }

        $tenant = Tenant::factory()->create();

        User::create([
            'tenant_id' => $tenant->id,
            'name' => 'Usuário Login',
            'email' => 'login@example.com',
            'password' => 'secret-password',
            'role' => UserRole::Admin,
        ]);

        $row = DB::selectOne('select * from werp_auth_lookup_user(?)', ['LOGIN@example.com']);

        $this->assertNotNull($row);
        $this->assertSame($tenant->id, $row->tenant_id);
        $this->assertSame('Usuário Login', $row->name);
        $this->assertSame('login@example.com', $row->email);
        $this->assertSame('admin', $row->role);
        $this->assertTrue((bool) $row->is_active);
        $this->assertSame(
            ['id', 'tenant_id', 'name', 'email', 'password', 'role', 'is_active'],
            array_keys((array) $row)
        );
    }
}
