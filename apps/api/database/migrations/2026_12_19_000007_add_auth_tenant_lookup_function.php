<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION werp_auth_lookup_tenant_id(p_user_id UUID)
            RETURNS UUID
            LANGUAGE sql
            STABLE
            SECURITY DEFINER
            SET search_path = public, pg_temp
            AS $$
                SELECT u.tenant_id
                FROM public.users AS u
                WHERE u.id = p_user_id
                LIMIT 1
            $$;

            REVOKE ALL ON FUNCTION werp_auth_lookup_tenant_id(UUID) FROM PUBLIC;
        SQL);

        $roleExists = DB::selectOne(
            'select 1 from pg_roles where rolname = ?',
            ['werp_app']
        ) !== null;

        if ($roleExists) {
            DB::statement(
                'GRANT EXECUTE ON FUNCTION werp_auth_lookup_tenant_id(UUID) TO werp_app'
            );
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        DB::statement('DROP FUNCTION IF EXISTS werp_auth_lookup_tenant_id(UUID)');
    }
};
