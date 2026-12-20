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
        Schema::create('companies', function (Blueprint $table): void {
            if (DB::getDriverName() === 'pgsql') {
                $table->uuid('id')->primary()->default(DB::raw('gen_random_uuid()'));
            } else {
                $table->uuid('id')->primary();
            }

            $table->uuid('tenant_id');
            if (DB::getDriverName() === 'pgsql') {
                $table->string('type', 30)->default('customer');
            } else {
                $table->enum('type', ['customer', 'supplier', 'partner'])->default('customer');
            }
            $table->string('name', 150);
            $table->string('document', 30)->nullable();
            $table->string('contact_name', 150)->nullable();
            $table->string('email', 150)->nullable();
            $table->string('phone', 40)->nullable();
            $table->text('address')->nullable();
            $table->text('notes')->nullable();
            $table->timestampTz('deleted_at')->nullable();
            $table->timestampTz('created_at')->useCurrent();
            $table->timestampTz('updated_at')->useCurrent();

            $table->index('tenant_id');
            $table->foreign('tenant_id')->references('id')->on('tenants')->cascadeOnDelete();
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement(
                "ALTER TABLE companies ADD CONSTRAINT companies_type_check CHECK (type IN ('customer', 'supplier', 'partner'))"
            );
        }

        $this->enableRls();
        $this->grantRuntimeAccessIfRoleExists();
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('DROP POLICY IF EXISTS companies_tenant_isolation ON companies');
            DB::statement('ALTER TABLE companies DISABLE ROW LEVEL SECURITY');
        }

        Schema::dropIfExists('companies');
    }

    private function enableRls(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        $predicate = "tenant_id = NULLIF(current_setting('app.current_tenant_id', true), '')::uuid";

        DB::statement('ALTER TABLE companies ENABLE ROW LEVEL SECURITY');
        DB::statement(
            "CREATE POLICY companies_tenant_isolation ON companies FOR ALL USING ({$predicate}) WITH CHECK ({$predicate})"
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
            'GRANT SELECT, INSERT, UPDATE, DELETE ON TABLE companies TO werp_app'
        );
    }
};
