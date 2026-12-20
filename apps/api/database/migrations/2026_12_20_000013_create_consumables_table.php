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
        Schema::create('consumables', function (Blueprint $table): void {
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
                $table->enum('type', ['electrode', 'wire', 'gas', 'other']);
            }
            $table->string('aws_classification', 80)->nullable();
            $table->string('batch_number', 80)->nullable();
            $table->string('certificate_number', 80)->nullable();
            $table->date('expiration_date')->nullable();
            if (DB::getDriverName() === 'pgsql') {
                $table->string('status', 30)->default('available');
            } else {
                $table->enum('status', ['available', 'consumed', 'expired'])->default('available');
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
                "ALTER TABLE consumables ADD CONSTRAINT consumables_type_check CHECK (type IN ('electrode', 'wire', 'gas', 'other'))"
            );
            DB::statement(
                "ALTER TABLE consumables ADD CONSTRAINT consumables_status_check CHECK (status IN ('available', 'consumed', 'expired'))"
            );
        }

        $this->enableRls();
        $this->grantRuntimeAccessIfRoleExists();
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('DROP POLICY IF EXISTS consumables_tenant_isolation ON consumables');
            DB::statement('ALTER TABLE consumables DISABLE ROW LEVEL SECURITY');
        }

        Schema::dropIfExists('consumables');
    }

    private function enableRls(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        $predicate = "tenant_id = NULLIF(current_setting('app.current_tenant_id', true), '')::uuid";

        DB::statement('ALTER TABLE consumables ENABLE ROW LEVEL SECURITY');
        DB::statement(
            "CREATE POLICY consumables_tenant_isolation ON consumables FOR ALL USING ({$predicate}) WITH CHECK ({$predicate})"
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
            'GRANT SELECT, INSERT, UPDATE, DELETE ON TABLE consumables TO werp_app'
        );
    }
};
