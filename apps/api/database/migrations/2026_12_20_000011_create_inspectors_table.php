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
        Schema::create('inspectors', function (Blueprint $table): void {
            if (DB::getDriverName() === 'pgsql') {
                $table->uuid('id')->primary()->default(DB::raw('gen_random_uuid()'));
            } else {
                $table->uuid('id')->primary();
            }

            $table->uuid('tenant_id');
            $table->string('name', 150);
            if (DB::getDriverName() === 'pgsql') {
                $table->string('certification_level', 30);
            } else {
                $table->enum('certification_level', ['level_1', 'level_2', 'level_3']);
            }
            if (DB::getDriverName() === 'pgsql') {
                $table->string('modality', 30)->nullable();
            } else {
                $table->enum('modality', ['evs', 'lp', 'pm', 'us', 'rx', 'vt'])->nullable();
            }
            $table->string('registration_code', 80)->nullable();
            $table->date('expiration_date');
            if (DB::getDriverName() === 'pgsql') {
                $table->string('status', 30)->default('active');
            } else {
                $table->enum('status', ['active', 'expired', 'inactive'])->default('active');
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
                "ALTER TABLE inspectors ADD CONSTRAINT inspectors_certification_level_check CHECK (certification_level IN ('level_1', 'level_2', 'level_3'))"
            );
            DB::statement(
                "ALTER TABLE inspectors ADD CONSTRAINT inspectors_modality_check CHECK (modality IS NULL OR modality IN ('evs', 'lp', 'pm', 'us', 'rx', 'vt'))"
            );
            DB::statement(
                "ALTER TABLE inspectors ADD CONSTRAINT inspectors_status_check CHECK (status IN ('active', 'expired', 'inactive'))"
            );
        }

        $this->enableRls();
        $this->grantRuntimeAccessIfRoleExists();
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('DROP POLICY IF EXISTS inspectors_tenant_isolation ON inspectors');
            DB::statement('ALTER TABLE inspectors DISABLE ROW LEVEL SECURITY');
        }

        Schema::dropIfExists('inspectors');
    }

    private function enableRls(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        $predicate = "tenant_id = NULLIF(current_setting('app.current_tenant_id', true), '')::uuid";

        DB::statement('ALTER TABLE inspectors ENABLE ROW LEVEL SECURITY');
        DB::statement(
            "CREATE POLICY inspectors_tenant_isolation ON inspectors FOR ALL USING ({$predicate}) WITH CHECK ({$predicate})"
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
            'GRANT SELECT, INSERT, UPDATE, DELETE ON TABLE inspectors TO werp_app'
        );
    }
};
