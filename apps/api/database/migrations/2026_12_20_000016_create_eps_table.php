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
        Schema::create('eps', function (Blueprint $table): void {
            if (DB::getDriverName() === 'pgsql') {
                $table->uuid('id')->primary()->default(DB::raw('gen_random_uuid()'));
            } else {
                $table->uuid('id')->primary();
            }

            $table->uuid('tenant_id');
            $table->uuid('rqps_id');
            $table->string('code', 80);
            $table->string('revision', 30);
            if (DB::getDriverName() === 'pgsql') {
                $table->string('process', 30);
            } else {
                $table->enum('process', ['tig', 'mig_mag', 'er', 'fcaw', 'saw', 'ofw']);
            }
            $table->text('description')->nullable();
            $table->text('essential_parameters')->nullable();
            if (DB::getDriverName() === 'pgsql') {
                $table->string('status', 30)->default('active');
            } else {
                $table->enum('status', ['active', 'superseded', 'archived'])->default('active');
            }
            $table->text('notes')->nullable();
            $table->timestampTz('deleted_at')->nullable();
            $table->timestampTz('created_at')->useCurrent();
            $table->timestampTz('updated_at')->useCurrent();

            $table->index('tenant_id');
            $table->index('rqps_id');
            $table->unique(['tenant_id', 'code']);
            $table->foreign('tenant_id')->references('id')->on('tenants')->cascadeOnDelete();
            $table->foreign('rqps_id')->references('id')->on('rqps')->restrictOnDelete();
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement(
                "ALTER TABLE eps ADD CONSTRAINT eps_process_check CHECK (process IN ('tig', 'mig_mag', 'er', 'fcaw', 'saw', 'ofw'))"
            );
            DB::statement(
                "ALTER TABLE eps ADD CONSTRAINT eps_status_check CHECK (status IN ('active', 'superseded', 'archived'))"
            );
        }

        $this->enableRls();
        $this->grantRuntimeAccessIfRoleExists();
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('DROP POLICY IF EXISTS eps_tenant_isolation ON eps');
            DB::statement('ALTER TABLE eps DISABLE ROW LEVEL SECURITY');
        }

        Schema::dropIfExists('eps');
    }

    private function enableRls(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        $predicate = "tenant_id = NULLIF(current_setting('app.current_tenant_id', true), '')::uuid";

        DB::statement('ALTER TABLE eps ENABLE ROW LEVEL SECURITY');
        DB::statement(
            "CREATE POLICY eps_tenant_isolation ON eps FOR ALL USING ({$predicate}) WITH CHECK ({$predicate})"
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
            'GRANT SELECT, INSERT, UPDATE, DELETE ON TABLE eps TO werp_app'
        );
    }
};
