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
        Schema::create('file_links', function (Blueprint $table): void {
            if (DB::getDriverName() === 'pgsql') {
                $table->uuid('id')->primary()->default(DB::raw('gen_random_uuid()'));
            } else {
                $table->uuid('id')->primary();
            }

            $table->uuid('tenant_id');
            $table->uuid('file_id');
            $table->string('entity_type', 50);
            $table->uuid('entity_id');
            $table->timestampTz('created_at')->useCurrent();

            $table->unique(['file_id', 'entity_type', 'entity_id']);
            $table->index(['tenant_id', 'entity_type', 'entity_id'], 'idx_file_links_entity');
            $table->index('file_id', 'idx_file_links_file');
            $table->foreign('tenant_id')->references('id')->on('tenants')->cascadeOnDelete();
            $table->foreign('file_id')->references('id')->on('files')->restrictOnDelete();
        });

        $this->enableRls();
        $this->grantRuntimeAccessIfRoleExists();
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('DROP POLICY IF EXISTS file_links_tenant_isolation ON file_links');
            DB::statement('ALTER TABLE file_links DISABLE ROW LEVEL SECURITY');
        }

        Schema::dropIfExists('file_links');
    }

    private function enableRls(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        $predicate = "tenant_id = NULLIF(current_setting('app.current_tenant_id', true), '')::uuid";

        DB::statement('ALTER TABLE file_links ENABLE ROW LEVEL SECURITY');
        DB::statement(
            "CREATE POLICY file_links_tenant_isolation ON file_links FOR ALL USING ({$predicate}) WITH CHECK ({$predicate})"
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
            'GRANT SELECT, INSERT, UPDATE, DELETE ON TABLE file_links TO werp_app'
        );
    }
};
