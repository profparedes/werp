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
        Schema::create('operational', function (Blueprint $table): void {
            if (DB::getDriverName() === 'pgsql') {
                $table->uuid('id')->primary()->default(DB::raw('gen_random_uuid()'));
            } else {
                $table->uuid('id')->primary();
            }

            $table->uuid('tenant_id');
            $table->string('name', 150);
            $table->string('function', 100);
            $table->string('registration_code', 50)->nullable();
            if (DB::getDriverName() === 'pgsql') {
                $table->string('status', 30)->default('active');
            } else {
                $table->enum('status', ['active', 'inactive', 'suspended'])->default('active');
            }
            $table->text('notes')->nullable();
            $table->timestampTz('deleted_at')->nullable();
            $table->timestampTz('created_at')->useCurrent();
            $table->timestampTz('updated_at')->useCurrent();

            $table->index('tenant_id');
            $table->foreign('tenant_id')->references('id')->on('tenants')->cascadeOnDelete();
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement(
                "ALTER TABLE operational ADD CONSTRAINT operational_status_check CHECK (status IN ('active', 'inactive', 'suspended'))"
            );
        }

        $this->enableRls();
        $this->grantRuntimeAccessIfRoleExists();
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('DROP POLICY IF EXISTS operational_tenant_isolation ON operational');
            DB::statement('ALTER TABLE operational DISABLE ROW LEVEL SECURITY');
        }

        Schema::dropIfExists('operational');
    }

    private function enableRls(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        $predicate = "tenant_id = NULLIF(current_setting('app.current_tenant_id', true), '')::uuid";

        DB::statement('ALTER TABLE operational ENABLE ROW LEVEL SECURITY');
        DB::statement(
            "CREATE POLICY operational_tenant_isolation ON operational FOR ALL USING ({$predicate}) WITH CHECK ({$predicate})"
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
            'GRANT SELECT, INSERT, UPDATE, DELETE ON TABLE operational TO werp_app'
        );
    }
};
