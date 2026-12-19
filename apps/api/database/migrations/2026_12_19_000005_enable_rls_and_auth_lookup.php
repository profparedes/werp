<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Tabelas de núcleo isoladas por tenant_id (tenants usa a própria coluna id).
     */
    private const TABLES = [
        'tenants' => 'id',
        'users' => 'tenant_id',
        'tenant_module_settings' => 'tenant_id',
        'audit_log' => 'tenant_id',
    ];

    public function up(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        foreach (self::TABLES as $table => $column) {
            $this->enableTenantIsolationPolicy($table, $column);
        }

        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION werp_auth_lookup_user(p_email TEXT)
            RETURNS TABLE (
                id UUID,
                tenant_id UUID,
                name VARCHAR(150),
                email VARCHAR(150),
                password VARCHAR(255),
                role VARCHAR(30),
                is_active BOOLEAN
            )
            LANGUAGE sql
            STABLE
            SECURITY DEFINER
            SET search_path = public, pg_temp
            AS $$
                SELECT u.id, u.tenant_id, u.name, u.email, u.password, u.role, u.is_active
                FROM public.users AS u
                WHERE lower(u.email) = lower(trim(p_email))
                LIMIT 1
            $$;

            REVOKE ALL ON FUNCTION werp_auth_lookup_user(TEXT) FROM PUBLIC;
        SQL);

        $roleExists = DB::selectOne(
            'select 1 from pg_roles where rolname = ?',
            ['werp_app']
        ) !== null;

        if ($roleExists) {
            DB::statement('GRANT EXECUTE ON FUNCTION werp_auth_lookup_user(TEXT) TO werp_app');
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        DB::statement('DROP FUNCTION IF EXISTS werp_auth_lookup_user(TEXT)');

        foreach (array_keys(self::TABLES) as $table) {
            DB::statement("DROP POLICY IF EXISTS {$table}_tenant_isolation ON {$table}");
            DB::statement("ALTER TABLE {$table} DISABLE ROW LEVEL SECURITY");
        }
    }

    private function enableTenantIsolationPolicy(string $table, string $column): void
    {
        $predicate = "{$column} = NULLIF(current_setting('app.current_tenant_id', true), '')::uuid";

        DB::statement("ALTER TABLE {$table} ENABLE ROW LEVEL SECURITY");
        DB::statement(
            "CREATE POLICY {$table}_tenant_isolation ON {$table} FOR ALL USING ({$predicate}) WITH CHECK ({$predicate})"
        );
    }
};
