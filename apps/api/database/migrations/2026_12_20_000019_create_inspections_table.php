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
        Schema::create('inspections', function (Blueprint $table): void {
            if (DB::getDriverName() === 'pgsql') {
                $table->uuid('id')->primary()->default(DB::raw('gen_random_uuid()'));
            } else {
                $table->uuid('id')->primary();
            }

            $table->uuid('tenant_id');
            $table->uuid('joint_id');
            $table->uuid('inspector_id');
            if (DB::getDriverName() === 'pgsql') {
                $table->string('type', 30);
            } else {
                $table->enum('type', ['evs', 'lp', 'pm', 'us', 'rx', 'vt']);
            }
            $table->string('code', 80);
            $table->date('inspection_date');
            if (DB::getDriverName() === 'pgsql') {
                $table->string('result', 30);
            } else {
                $table->enum('result', ['approved', 'rejected', 'pending']);
            }
            $table->text('notes')->nullable();
            $table->timestampTz('deleted_at')->nullable();
            $table->timestampTz('created_at')->useCurrent();
            $table->timestampTz('updated_at')->useCurrent();

            $table->index('tenant_id');
            $table->index('joint_id');
            $table->index('inspector_id');
            $table->unique(['tenant_id', 'code']);
            $table->foreign('tenant_id')->references('id')->on('tenants')->cascadeOnDelete();
            $table->foreign('joint_id')->references('id')->on('joints')->restrictOnDelete();
            $table->foreign('inspector_id')->references('id')->on('inspectors')->restrictOnDelete();
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement(
                "ALTER TABLE inspections ADD CONSTRAINT inspections_type_check CHECK (type IN ('evs', 'lp', 'pm', 'us', 'rx', 'vt'))"
            );
            DB::statement(
                "ALTER TABLE inspections ADD CONSTRAINT inspections_result_check CHECK (result IN ('approved', 'rejected', 'pending'))"
            );
        }

        $this->enableRls();
        $this->grantRuntimeAccessIfRoleExists();
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('DROP POLICY IF EXISTS inspections_tenant_isolation ON inspections');
            DB::statement('ALTER TABLE inspections DISABLE ROW LEVEL SECURITY');
        }

        Schema::dropIfExists('inspections');
    }

    private function enableRls(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        $predicate = "tenant_id = NULLIF(current_setting('app.current_tenant_id', true), '')::uuid";

        DB::statement('ALTER TABLE inspections ENABLE ROW LEVEL SECURITY');
        DB::statement(
            "CREATE POLICY inspections_tenant_isolation ON inspections FOR ALL USING ({$predicate}) WITH CHECK ({$predicate})"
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
            'GRANT SELECT, INSERT, UPDATE, DELETE ON TABLE inspections TO werp_app'
        );
    }
};
