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
        Schema::create('equipments', function (Blueprint $table): void {
            if (DB::getDriverName() === 'pgsql') {
                $table->uuid('id')->primary()->default(DB::raw('gen_random_uuid()'));
            } else {
                $table->uuid('id')->primary();
            }

            $table->uuid('tenant_id');
            $table->string('name', 150);
            if (DB::getDriverName() === 'pgsql') {
                $table->string('type', 30);
            } else {
                $table->enum('type', ['welding_machine', 'oven', 'instrument', 'other']);
            }
            $table->string('serial_number', 80);
            $table->string('manufacturer', 150)->nullable();
            $table->string('model', 150)->nullable();
            $table->date('last_calibration_date')->nullable();
            $table->date('calibration_expiration_date')->nullable();
            if (DB::getDriverName() === 'pgsql') {
                $table->string('status', 30)->default('active');
            } else {
                $table->enum('status', ['active', 'maintenance', 'inactive'])->default('active');
            }
            $table->text('notes')->nullable();
            $table->timestampTz('deleted_at')->nullable();
            $table->timestampTz('created_at')->useCurrent();
            $table->timestampTz('updated_at')->useCurrent();

            $table->index('tenant_id');
            $table->unique(['tenant_id', 'serial_number']);
            $table->foreign('tenant_id')->references('id')->on('tenants')->cascadeOnDelete();
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement(
                "ALTER TABLE equipments ADD CONSTRAINT equipments_type_check CHECK (type IN ('welding_machine', 'oven', 'instrument', 'other'))"
            );
            DB::statement(
                "ALTER TABLE equipments ADD CONSTRAINT equipments_status_check CHECK (status IN ('active', 'maintenance', 'inactive'))"
            );
            DB::statement(
                'ALTER TABLE equipments ADD CONSTRAINT equipments_calibration_dates_check CHECK (last_calibration_date IS NULL OR calibration_expiration_date IS NULL OR calibration_expiration_date >= last_calibration_date)'
            );
        }

        $this->enableRls();
        $this->grantRuntimeAccessIfRoleExists();
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('DROP POLICY IF EXISTS equipments_tenant_isolation ON equipments');
            DB::statement('ALTER TABLE equipments DISABLE ROW LEVEL SECURITY');
        }

        Schema::dropIfExists('equipments');
    }

    private function enableRls(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        $predicate = "tenant_id = NULLIF(current_setting('app.current_tenant_id', true), '')::uuid";

        DB::statement('ALTER TABLE equipments ENABLE ROW LEVEL SECURITY');
        DB::statement(
            "CREATE POLICY equipments_tenant_isolation ON equipments FOR ALL USING ({$predicate}) WITH CHECK ({$predicate})"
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
            'GRANT SELECT, INSERT, UPDATE, DELETE ON TABLE equipments TO werp_app'
        );
    }
};
