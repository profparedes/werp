<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('folders', function (Blueprint $table): void {
            if (DB::getDriverName() === 'pgsql') {
                $table->uuid('id')->default(DB::raw('gen_random_uuid()'));
            } else {
                $table->uuid('id');
            }

            // Primary key explícita antes da self-FK: no PostgreSQL o comando
            // PRIMARY KEY é emitido em ALTER TABLE e precisa existir antes da FK.
            $table->primary('id');

            $table->uuid('tenant_id');
            $table->uuid('parent_id')->nullable();
            $table->string('name', 150);
            $table->timestampTz('created_at')->useCurrent();
            $table->timestampTz('updated_at')->useCurrent();

            $table->index('tenant_id');
            $table->index('parent_id');
            $table->foreign('tenant_id')->references('id')->on('tenants')->cascadeOnDelete();
            $table->foreign('parent_id')->references('id')->on('folders')->cascadeOnDelete();
        });

        // O UNIQUE tradicional do PostgreSQL considera NULLs distintos e permitiria
        // pastas raiz duplicadas (parent_id IS NULL). Índices únicos parciais cobrem
        // ambos os casos: pastas com pai e pastas raiz.
        if (in_array(DB::getDriverName(), ['pgsql', 'sqlite'], true)) {
            DB::statement(
                'CREATE UNIQUE INDEX folders_tenant_parent_name_unique ON folders (tenant_id, parent_id, name) WHERE parent_id IS NOT NULL'
            );
            DB::statement(
                'CREATE UNIQUE INDEX folders_tenant_root_name_unique ON folders (tenant_id, name) WHERE parent_id IS NULL'
            );
        } else {
            Schema::table('folders', function (Blueprint $table): void {
                $table->unique(['tenant_id', 'parent_id', 'name']);
            });
        }

        $this->enableRls();
        $this->grantRuntimeAccessIfRoleExists();
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('DROP POLICY IF EXISTS folders_tenant_isolation ON folders');
            DB::statement('ALTER TABLE folders DISABLE ROW LEVEL SECURITY');
        }

        Schema::dropIfExists('folders');
    }

    private function enableRls(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        $predicate = "tenant_id = NULLIF(current_setting('app.current_tenant_id', true), '')::uuid";

        DB::statement('ALTER TABLE folders ENABLE ROW LEVEL SECURITY');
        DB::statement(
            "CREATE POLICY folders_tenant_isolation ON folders FOR ALL USING ({$predicate}) WITH CHECK ({$predicate})"
        );
    }

    private function grantRuntimeAccessIfRoleExists(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        $roleExists = DB::selectOne(
            'select 1 from pg_roles where rolname = ?',
            ['werp_app']
        ) !== null;

        if (! $roleExists) {
            return;
        }

        DB::statement(
            'GRANT SELECT, INSERT, UPDATE, DELETE ON TABLE folders TO werp_app'
        );
    }
};
