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
        Schema::create('joints', function (Blueprint $table): void {
            if (DB::getDriverName() === 'pgsql') {
                $table->uuid('id')->primary()->default(DB::raw('gen_random_uuid()'));
            } else {
                $table->uuid('id')->primary();
            }

            $table->uuid('tenant_id');
            $table->uuid('project_id');
            $table->string('code', 80);
            $table->uuid('welder_id');
            $table->uuid('eps_id');
            if (DB::getDriverName() === 'pgsql') {
                $table->string('joint_type', 30)->nullable();
            } else {
                $table->enum('joint_type', ['butt', 'fillet', 'tee', 'corner', 'lap'])->nullable();
            }
            if (DB::getDriverName() === 'pgsql') {
                $table->string('position', 10)->nullable();
            } else {
                $table->enum('position', ['1g', '2g', '3g', '4g', '5g', '6g', '6gr'])->nullable();
            }
            $table->uuid('consumable_id')->nullable();
            $table->uuid('equipment_id')->nullable();
            $table->date('weld_date')->nullable();
            $table->date('inspection_date')->nullable();
            if (DB::getDriverName() === 'pgsql') {
                $table->string('status', 30)->default('pending');
            } else {
                $table->enum('status', ['pending', 'welded', 'approved', 'rejected'])->default('pending');
            }
            $table->text('notes')->nullable();
            $table->timestampTz('deleted_at')->nullable();
            $table->timestampTz('created_at')->useCurrent();
            $table->timestampTz('updated_at')->useCurrent();

            $table->index('tenant_id');
            $table->index('project_id');
            $table->index('welder_id');
            $table->index('eps_id');
            $table->index('consumable_id');
            $table->index('equipment_id');
            $table->unique(['tenant_id', 'project_id', 'code']);
            $table->foreign('tenant_id')->references('id')->on('tenants')->cascadeOnDelete();
            $table->foreign('project_id')->references('id')->on('projects')->restrictOnDelete();
            $table->foreign('welder_id')->references('id')->on('welders')->restrictOnDelete();
            $table->foreign('eps_id')->references('id')->on('eps')->restrictOnDelete();
            $table->foreign('consumable_id')->references('id')->on('consumables')->nullOnDelete();
            $table->foreign('equipment_id')->references('id')->on('equipments')->nullOnDelete();
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement(
                "ALTER TABLE joints ADD CONSTRAINT joints_joint_type_check CHECK (joint_type IS NULL OR joint_type IN ('butt', 'fillet', 'tee', 'corner', 'lap'))"
            );
            DB::statement(
                "ALTER TABLE joints ADD CONSTRAINT joints_position_check CHECK (position IS NULL OR position IN ('1g', '2g', '3g', '4g', '5g', '6g', '6gr'))"
            );
            DB::statement(
                "ALTER TABLE joints ADD CONSTRAINT joints_status_check CHECK (status IN ('pending', 'welded', 'approved', 'rejected'))"
            );
            DB::statement(
                'ALTER TABLE joints ADD CONSTRAINT joints_dates_check CHECK (weld_date IS NULL OR inspection_date IS NULL OR inspection_date >= weld_date)'
            );
        }

        $this->enableRls();
        $this->grantRuntimeAccessIfRoleExists();
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('DROP POLICY IF EXISTS joints_tenant_isolation ON joints');
            DB::statement('ALTER TABLE joints DISABLE ROW LEVEL SECURITY');
        }

        Schema::dropIfExists('joints');
    }

    private function enableRls(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        $predicate = "tenant_id = NULLIF(current_setting('app.current_tenant_id', true), '')::uuid";

        DB::statement('ALTER TABLE joints ENABLE ROW LEVEL SECURITY');
        DB::statement(
            "CREATE POLICY joints_tenant_isolation ON joints FOR ALL USING ({$predicate}) WITH CHECK ({$predicate})"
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
            'GRANT SELECT, INSERT, UPDATE, DELETE ON TABLE joints TO werp_app'
        );
    }
};
