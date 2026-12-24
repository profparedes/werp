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
            CREATE OR REPLACE FUNCTION werp_job_list_tenant_ids()
            RETURNS TABLE (tenant_id UUID)
            LANGUAGE sql
            STABLE
            SECURITY DEFINER
            SET search_path = public, pg_temp
            AS $$
                SELECT t.id AS tenant_id
                FROM public.tenants AS t
                ORDER BY t.id
            $$;

            REVOKE ALL ON FUNCTION werp_job_list_tenant_ids() FROM PUBLIC;
        SQL);

        $roleExists = DB::selectOne(
            'select 1 from pg_roles where rolname = ?',
            ['werp_app']
        ) !== null;

        if ($roleExists) {
            DB::statement(
                'GRANT EXECUTE ON FUNCTION werp_job_list_tenant_ids() TO werp_app'
            );
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        DB::statement('DROP FUNCTION IF EXISTS werp_job_list_tenant_ids()');
    }
};
