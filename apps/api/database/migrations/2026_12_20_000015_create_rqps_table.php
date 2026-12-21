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
        Schema::create('rqps', function (Blueprint $table): void {
            if (DB::getDriverName() === 'pgsql') {
                $table->uuid('id')->primary()->default(DB::raw('gen_random_uuid()'));
            } else {
                $table->uuid('id')->primary();
            }

            $table->uuid('tenant_id');
            $table->string('code', 80);
            $table->string('title', 150);
            if (DB::getDriverName() === 'pgsql') {
                $table->string('process', 30);
            } else {
                $table->enum('process', ['tig', 'mig_mag', 'er', 'fcaw', 'saw', 'ofw']);
            }
            if (DB::getDriverName() === 'pgsql') {
                $table->string('standard', 30)->nullable();
            } else {
                $table->enum('standard', ['asme_ix', 'aws_d1_1', 'api_1104', 'iso_9606', 'other'])->nullable();
            }
            $table->string('thickness_range', 80)->nullable();
            $table->string('revision', 30)->nullable();
            $table->date('issue_date');
            $table->date('expiration_date')->nullable();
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
            $table->unique(['tenant_id', 'code']);
            $table->foreign('tenant_id')->references('id')->on('tenants')->cascadeOnDelete();
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement(
                "ALTER TABLE rqps ADD CONSTRAINT rqps_process_check CHECK (process IN ('tig', 'mig_mag', 'er', 'fcaw', 'saw', 'ofw'))"
            );
            DB::statement(
                "ALTER TABLE rqps ADD CONSTRAINT rqps_standard_check CHECK (standard IS NULL OR standard IN ('asme_ix', 'aws_d1_1', 'api_1104', 'iso_9606', 'other'))"
            );
            DB::statement(
                "ALTER TABLE rqps ADD CONSTRAINT rqps_status_check CHECK (status IN ('active', 'superseded', 'archived'))"
            );
            DB::statement(
                'ALTER TABLE rqps ADD CONSTRAINT rqps_dates_check CHECK (expiration_date IS NULL OR expiration_date >= issue_date)'
            );
        }

        $this->enableRls();
        $this->grantRuntimeAccessIfRoleExists();
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('DROP POLICY IF EXISTS rqps_tenant_isolation ON rqps');
            DB::statement('ALTER TABLE rqps DISABLE ROW LEVEL SECURITY');
        }

        Schema::dropIfExists('rqps');
    }

    private function enableRls(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        $predicate = "tenant_id = NULLIF(current_setting('app.current_tenant_id', true), '')::uuid";

        DB::statement('ALTER TABLE rqps ENABLE ROW LEVEL SECURITY');
        DB::statement(
            "CREATE POLICY rqps_tenant_isolation ON rqps FOR ALL USING ({$predicate}) WITH CHECK ({$predicate})"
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
            'GRANT SELECT, INSERT, UPDATE, DELETE ON TABLE rqps TO werp_app'
        );
    }
};
